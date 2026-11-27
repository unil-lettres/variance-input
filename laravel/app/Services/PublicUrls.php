<?php

namespace App\Services;

/** Outbound URL compatibility only; callers still qualify identity and access. */
final class PublicUrls
{
    public static function comparison(string $author, string $work, string $comparison): string
    {
        return '/'.$author.'/'.$work.'/comparaison/'.$comparison;
    }

    public static function reader(string $canonical): string
    {
        return '/reader-preview'.$canonical;
    }

    public static function facsimileBase(string $canonical, string $role): string
    {
        return self::reader($canonical).'/facsimiles/'.$role.'/';
    }

    public static function report(string $canonical, ?string $role = null): string
    {
        return self::reader($canonical).'/signaler'.($role === null ? '' : '?side='.$role);
    }

    public static function notice(string $filename): string
    {
        return '/uploads/pdf/'.rawurlencode($filename);
    }

    public static function cover(string $filename): string
    {
        // Preserve existing stored names and Blade escaping; no data/URL rewrite.
        return '/uploads_images/'.$filename;
    }
}
