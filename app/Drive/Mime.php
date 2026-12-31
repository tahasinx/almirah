<?php

namespace App\Drive;

use Symfony\Component\Mime\MimeTypes;

class Mime
{
    private const TEXT = ['application/json', 'application/xml', 'application/javascript', 'application/x-sh', 'application/sql', 'application/x-httpd-php', 'application/x-yaml', 'application/yaml', 'application/toml'];

    /** The ending decides, because browsers and phones often send nothing useful. */
    public static function of(string $name, ?string $given = null): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $own = ['md' => 'text/markdown', 'ts' => 'text/x-typescript', 'tsx' => 'text/x-typescript', 'php' => 'text/x-php', 'py' => 'text/x-python', 'vue' => 'text/x-vue', 'blade' => 'text/x-php', 'log' => 'text/plain', 'csv' => 'text/csv', 'webp' => 'image/webp', 'm4a' => 'audio/mp4', 'cs' => 'text/x-csharp', 'js' => 'text/javascript', 'yml' => 'application/yaml', 'yaml' => 'application/yaml'];
        $known = $own[$extension] ?? ($extension === '' ? null : (MimeTypes::getDefault()->getMimeTypes($extension)[0] ?? null));
        $given = $given && preg_match('#^[\w.+-]+/[\w.+-]+$#', $given) && $given !== 'application/octet-stream' ? strtolower($given) : null;

        return $known ?? $given ?? 'application/octet-stream';
    }

    public static function isText(string $mime): bool
    {
        return str_starts_with($mime, 'text/') || in_array($mime, self::TEXT, true);
    }

    /** Pictures, sound and film that a browser shows without running anything. */
    public static function isSafeInline(string $mime): bool
    {
        return in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'image/x-icon', 'image/svg+xml', 'application/pdf'], true)
            || str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/');
    }
}
