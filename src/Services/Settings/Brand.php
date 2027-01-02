<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\BrandController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Settings\SettingsRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Locales;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Panel\SettingsScope;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\Factors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class Brand
{
    private const KEYS = ['brand', 'brand_en', 'color', 'logo_mode', 'logo_text', 'logo_color', 'logo', 'favicon', 'hero', 'title', 'subtitle', 'title_en', 'subtitle_en'];

    private const ASSETS = ['logo' => 512, 'favicon' => 256, 'hero' => 2000];

    private static function scope(array $panel): string
    {
        return SettingsScope::forPanel($panel['id']);
    }

    private static function stored(array $panel): array
    {
        $row = Models\Settings\BrandSetting::query()->toBase()->where('scope', self::scope($panel))->first();
        $data = $row ? json_decode($row->content, true, 16, JSON_THROW_ON_ERROR) : [];

        return ['version' => $row->version ?? hash('sha256', self::scope($panel))] + $data;
    }

    public static function read(array $panel, bool $public = false): array
    {
        $data = self::stored($panel);
        $texts = BrandTranslations::read($panel, $data, $public);
        $default = app(Locales::class)->preferred($panel);
        if ($texts[$default]['brand'] === '') {
            $texts[$default]['brand'] = $panel['brand'] ?? $panel['name'];
        }
        $data = array_diff_key($data, array_flip(['brand', 'title', 'subtitle', 'brand_en', 'title_en', 'subtitle_en']));
        $result = ['version' => $data['version'], 'translations' => $texts] + array_intersect_key($data, array_flip(self::KEYS)) + [
            'brand' => $texts[$default]['brand'], 'brand_en' => '', 'color' => $panel['color'] ?? '#3457d5',
            'logo_mode' => empty($data['logo']) ? 'initials' : 'custom', 'logo_text' => '', 'logo_color' => '', 'logo' => '', 'favicon' => '', 'hero' => '', 'title' => '', 'subtitle' => '', 'title_en' => '', 'subtitle_en' => ''];

        if ($public) {
            $result['uses_default_color'] = ! isset($data['color']);
        }

        return BrandTranslations::legacy($result, $texts);
    }

    /** @deprecated 兼容旧路由缓存。 */
    public function __invoke(Request $request, Registry $registry): JsonResponse
    {
        return (new BrandController)($request, $registry);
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
        $input = SettingsRequest::check($r, $endpoint);
        $before = self::read($panel);
        if (! $edit) {
            return ['app_name' => $panel['app_name'] ?? strtolower(trim(config('app.name', '')))] + $before;
        }
        if ($input['version'] !== $before['version']) {
            throw new Denied('stale_brand', 409);
        }
        if ($input['logo_mode'] === 'custom' && empty($input['logo'])) {
            throw new Denied('missing_logo', 422);
        }
        if (isset($input['password'])) {
            $factor->reauthenticate($identity, $input);
        }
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
        $stored = self::stored($panel);
        $content['translations'] = BrandTranslations::merge($panel, $stored, $input);
        foreach (app(Locales::class)->available([]) as $code => $language) {
            if (isset($language['legacy']) && ! isset($before['translations'][$code])) {
                foreach (['brand', 'title', 'subtitle'] as $field) {
                    $key = $field.$language['legacy'];
                    $content[$key] = $stored[$key] ?? '';
                }
            }
        }
        $version = (string) Str::uuid();
        $details['changed'] = array_keys(array_filter($content, static fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));
        $details['before'] = array_intersect_key($before, $content);
        $details['after'] = $content;
        $details['after']['translations'] = array_intersect_key($content['translations'], $before['translations']);
        if (isset($input['reason'])) {
            $details['reason'] = $input['reason'];
        }
        Models\Settings\BrandSetting::query()->toBase()->updateOrInsert(['scope' => self::scope($panel)], ['version' => $version, 'content' => json_encode($content, JSON_THROW_ON_ERROR)]);

        return self::read($panel);
    }
}
