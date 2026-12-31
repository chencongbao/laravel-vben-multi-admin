<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management;

use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Security\Factors;
use Chencongbao\LaravelVbenMultiAdmin\Security\Fields;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class Brand
{
    private const KEYS = ['brand', 'brand_en', 'color', 'logo_mode', 'logo_text', 'logo_color', 'logo', 'favicon', 'hero', 'title', 'subtitle', 'title_en', 'subtitle_en'];

    private const ASSETS = ['logo' => 512, 'favicon' => 256, 'hero' => 2000];

    private static function scope(array $panel): string
    {
        return Catalog::scope($panel['id'], strtolower(trim(config('app.name', ''))));
    }

    private static function label(array $panel, string $locale): string
    {
        $key = strtolower(trim($panel['lang_key'] ?? config('app.name', '')));
        if (preg_match('/^[a-z0-9_-]+$/D', $key) && app('translator')->hasForLocale('admin.'.$key, $locale)) {
            $name = app('translator')->get('admin.'.$key, [], $locale, false);
            if (is_string($name)) {
                return $name;
            }
        }

        return $locale === 'en' ? '' : ($panel['brand'] ?? $panel['name']);
    }

    public static function read(array $panel): array
    {
        $row = Models\BrandSetting::query()->toBase()->where('scope', self::scope($panel))->first();
        $data = $row ? json_decode($row->content, true, 16, JSON_THROW_ON_ERROR) : [];

        return ['version' => $row->version ?? hash('sha256', self::scope($panel))] + array_intersect_key($data, array_flip(self::KEYS)) + [
            'brand' => self::label($panel, 'zh_CN'), 'brand_en' => self::label($panel, 'en'), 'color' => $panel['color'] ?? '#3457d5',
            'logo_mode' => empty($data['logo']) ? 'initials' : 'custom', 'logo_text' => '', 'logo_color' => '', 'logo' => '', 'favicon' => '', 'hero' => '', 'title' => '', 'subtitle' => '', 'title_en' => '', 'subtitle_en' => ''];
    }

    public function __invoke(Request $r, Registry $registry)
    {
        $panel = $registry->get($r->route('panelId'));
        $data = self::read($panel);
        $response = response()->json($data, 200, ['Cache-Control' => 'private, no-cache', 'X-Content-Type-Options' => 'nosniff']);
        $response->setEtag(hash('sha256', $response->getContent()));
        $response->isNotModified($r);

        return $response;
    }

    private static function image(string $key, string $uri): string
    {
        if ($uri === '') {
            return '';
        }
        if (! preg_match('~^data:image/(png|jpeg|webp);base64,~D', $uri, $m)) {
            throw new Denied('invalid_image', 422);
        }
        $bytes = base64_decode(substr($uri, strlen($m[0])), true);
        $size = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $size || $size['mime'] !== 'image/'.$m[1] || max($size[0], $size[1]) > self::ASSETS[$key] || ! function_exists('imagecreatefromstring') || ! ($image = @imagecreatefromstring($bytes))) {
            throw new Denied('invalid_image', 422);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        try {
            if ($m[1] === 'jpeg') {
                imagejpeg($image, null, 90);
            } else {
                imagepng($image);
            }
            $out = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $out || strlen($out) > ($key === 'hero' ? 600000 : 120000)) {
            throw new Denied('image_too_large', 422);
        }

        return 'data:image/'.($m[1] === 'jpeg' ? 'jpeg' : 'png').';base64,'.base64_encode($out);
    }

    public static function handle(Request $r, array $panel, Context $ctx, Factors $factor, IdentityProvider $identity, string $endpoint, array &$event, array &$details): array
    {
        $edit = $endpoint === 'manage/brand/edit';
        $prefix = $ctx->panel.'.manage.';
        $event['permission'] = $prefix.'brand.'.($edit ? 'edit' : 'read');
        if (! in_array($event['permission'], $ctx->permissions, true) || ! in_array($prefix.'brand.read', $ctx->permissions, true) || ! in_array($prefix.'settings.read', $ctx->permissions, true) || (isset($panel['brand_subject']) && $panel['brand_subject'] !== $ctx->subject)) {
            throw new Denied('missing_permission');
        }
        $input = Fields::check($r, $endpoint);
        $before = self::read($panel);
        if (! $edit) {
            return ['app_name' => strtolower(trim(config('app.name', '')))] + $before;
        }
        if ($input['version'] !== $before['version']) {
            throw new Denied('stale_brand', 409);
        }
        if ($input['logo_mode'] === 'custom' && empty($input['logo'])) {
            throw new Denied('missing_logo', 422);
        }
        $factor->reauthenticate($identity, $input);
        $content = [];
        foreach (self::KEYS as $key) {
            $value = $input[$key] ?? '';
            if (isset(self::ASSETS[$key])) {
                $content[$key] = $value === $before[$key] ? $value : self::image($key, $value);
            } else {
                if (preg_match('/[\pC<>]/u', $value)) {
                    throw new Denied('invalid_brand', 422);
                }
                $content[$key] = trim($value);
            }
        }
        $version = (string) Str::uuid();
        $details['changed'] = array_keys(array_diff_assoc($content, $before));
        $details['before'] = array_intersect_key($before, $content);
        $details['after'] = $content;
        $details['reason'] = $input['reason'];
        Models\BrandSetting::query()->toBase()->updateOrInsert(['scope' => self::scope($panel)], ['version' => $version, 'content' => json_encode($content, JSON_THROW_ON_ERROR)]);

        return ['version' => $version] + $content;
    }
}
