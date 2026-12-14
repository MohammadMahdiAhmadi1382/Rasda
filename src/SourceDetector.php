<?php
namespace Velox\Rasda;

class SourceDetector
{
    private const HOSTS = [
        'google' => '/(^|\.)google(\.com?)?\.[a-z]{2,3}$/', 'torob' => '/(^|\.)torob\.com$/',
        'digikala' => '/(^|\.)digikala\.com$/', 'instagram' => '/(^|\.)instagram\.com$/',
        'telegram' => '/(^|\.)(t\.me|telegram\.org)$/',
    ];

    public static function detect(?string $ref, array $utm, bool $adClick, array $own): string
    {
        $src = strtolower($utm['source'] ?? '');
        $medium = strtolower($utm['medium'] ?? '');
        if ($adClick || in_array($medium, ['cpc', 'ppc', 'paid', 'display', 'ads'], true)) return 'advertising';
        if ($medium === 'email' || $src === 'email') return 'email';
        if ($src !== '') return isset(self::HOSTS[$src]) ? $src : 'other';
        if (!$ref) return 'direct';
        if (in_array($ref, $own, true)) return 'unattributed';
        foreach (self::HOSTS as $name => $re) if (preg_match($re, $ref)) return $name;
        return 'referral';
    }
}
