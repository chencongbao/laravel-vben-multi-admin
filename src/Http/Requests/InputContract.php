<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class InputContract
{
    public static function transport(Request $request): void
    {
        $body = $request->getContent();
        if (strlen($body) > 2097152) {
            throw new Denied('invalid_size', 422);
        }
        if (strlen((string) $request->server->get('QUERY_STRING', '')) > 16384) {
            throw new Denied('invalid_size', 422);
        }
        if ($request->getRealMethod() !== $request->method() || $request->files->count() || $request->headers->has('X-HTTP-Method-Override')) {
            throw new Denied('invalid_transport', 422);
        }
        if ($request->isMethod('POST')) {
            if (! preg_match('~^application/(?:[a-z0-9.+-]+\+)?json(?:\s*;|$)~iD', (string) $request->header('Content-Type')) || $request->query->count() || $request->server->get('QUERY_STRING', '') !== '') {
                throw new Denied('invalid_transport', 422);
            }
            if (! json_validate($body, 32) || (! str_starts_with(ltrim($body), '{') && trim($body) !== '[]')) {
                throw new Denied('invalid_form', 422);
            }
            self::uniqueKeys($body);

            return;
        }
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || ! in_array($body, ['', '[]', '{}'], true)) {
            throw new Denied('invalid_transport', 422);
        }
        $query = (string) $request->server->get('QUERY_STRING', '');
        if ($query === '') {
            return;
        }
        $seen = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $raw] = array_pad(explode('=', $pair, 2), 2, '');
            $key = urldecode($name);
            $value = urldecode($raw);
            if (! mb_check_encoding($value, 'UTF-8') || trim($value) !== $value || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw new Denied('invalid_fields', 422);
            }
            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $key) || isset($seen[$key]) || ! $request->query->has($key)) {
                throw new Denied('invalid_fields', 422);
            }
            $seen[$key] = true;
        }
    }

    // JSON was syntax-checked above. Decode member names before comparing escaped spellings.
    private static function uniqueKeys(string $body): void
    {
        $depth = 0;
        $objects = [];
        $length = strlen($body);
        for ($i = 0; $i < $length; $i++) {
            $char = $body[$i];
            if ($char === '{') {
                $objects[++$depth] = [];
            } elseif ($char === '}') {
                unset($objects[$depth--]);
            } elseif ($char === '"') {
                $start = $i++;
                while ($body[$i] !== '"') {
                    $i += $body[$i] === chr(92) ? 2 : 1;
                }
                $next = $i + 1;
                $next += strspn($body, " \n\t\r", $next);
                if (($body[$next] ?? '') === ':') {
                    $key = json_decode(substr($body, $start, $i - $start + 1), true, 2, JSON_THROW_ON_ERROR);
                    if ($key === '' || in_array($key, ['__proto__', 'constructor', 'prototype'], true) || ctype_digit($key) || isset($objects[$depth][$key]) || strlen($key) > 128 || preg_match('/[.\x00-\x1f*]/', $key)) {
                        throw new Denied('invalid_fields', 422);
                    }
                    $objects[$depth][$key] = true;
                }
            }
        }
    }

    public static function validated(Request $request, array $rules): array
    {
        $write = $request->isMethod('POST');
        $data = $write ? $request->json()->all() : $request->query->all();
        $raw = $write ? json_decode($request->getContent(), false, 32, JSON_THROW_ON_ERROR) : null;
        foreach ($data as $key => $value) {
            if (! is_string($key) || ! isset($rules[$key]) || str_contains($key, '.')) {
                throw new Denied('invalid_fields', 422);
            }
            $tokens = is_array($rules[$key]) ? $rules[$key] : explode('|', $rules[$key]);
            if (is_array($value)) {
                foreach ($tokens as $token) {
                    if (is_string($token) && preg_match('/^(?:max|size):([0-9]+)$/D', $token, $limit) && count($value) > (int) $limit[1]) {
                        throw new Denied('invalid_fields', 422);
                    }
                }
            }
            if ($write) {
                if (in_array('list', $tokens, true) && ! is_array($raw->{$key} ?? null)) {
                    throw new Denied('invalid_fields', 422);
                }
            } elseif (is_array($value) || (in_array('integer', $tokens, true) && (! is_string($value) || ! preg_match('/^(0|[1-9][0-9]*)$/D', $value)))) {
                throw new Denied('invalid_fields', 422);
            }
        }
        if ($write) {
            foreach ($rules as $field => $rule) {
                $parts = is_array($rule) ? $rule : explode('|', $rule);
                foreach (['integer', 'boolean'] as $type) {
                    if (in_array($type, $parts, true)) {
                        $rules[$field] = [...$parts, $type.':strict'];
                    }
                }
            }
        }
        $validator = Validator::make($data, $rules)->stopOnFirstFailure();
        if ($validator->fails()) {
            throw new Denied('invalid_fields', 422);
        }

        $validated = $validator->validated();
        self::checkShape($data, $validated);

        return array_replace(array_intersect_key($data, $validated), $validated);
    }

    public static function checkShape(array $data, array $validated): void
    {
        if (array_diff_key($data, $validated)) {
            throw new Denied('invalid_fields', 422);
        }
        foreach ($data as $key => $value) {
            if (is_array($value) && is_array($validated[$key])) {
                self::checkShape($value, $validated[$key]);
            }
        }
    }
}
