<?php declare(strict_types=1);

namespace Loki\Components\Util\Security;

/**
 * Redirects may point to external hosts (like payment providers), but only via http(s) or an absolute path
 */
class RedirectUrl
{
    private const ALLOWED_SCHEMES = ['http', 'https'];

    public function sanitize(string $url): string
    {
        return $this->isSafe($url) ? $url : '';
    }

    public function isSafe(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return false === str_starts_with($url, '//');
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (false === is_string($scheme) || false === in_array(strtolower($scheme), self::ALLOWED_SCHEMES, true)) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '';
    }
}
