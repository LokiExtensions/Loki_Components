<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Util\Security;

use Loki\Components\Util\Security\RedirectUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RedirectUrlTest extends TestCase
{
    #[DataProvider('getSafeUrls')]
    public function testSafeUrlsAreKept(string $url): void
    {
        $this->assertTrue((new RedirectUrl())->isSafe($url));
        $this->assertSame($url, (new RedirectUrl())->sanitize($url));
    }

    #[DataProvider('getUnsafeUrls')]
    public function testUnsafeUrlsAreDropped(string $url): void
    {
        $this->assertFalse((new RedirectUrl())->isSafe($url));
        $this->assertSame('', (new RedirectUrl())->sanitize($url));
    }

    public static function getSafeUrls(): array
    {
        return [
            'https' => ['https://example.com/checkout'],
            'http' => ['http://example.com/checkout?foo=bar#baz'],
            'uppercase scheme' => ['HTTPS://example.com/'],
            'external payment provider' => ['https://pay.example.org/session/123'],
            'absolute path' => ['/checkout/cart'],
        ];
    }

    public static function getUnsafeUrls(): array
    {
        return [
            'empty' => [''],
            'javascript' => ['javascript:alert(1)'],
            'javascript uppercase' => ['JavaScript:alert(1)'],
            'javascript with leading whitespace' => [" \tjavascript:alert(1)"],
            'javascript with embedded tab' => ["java\tscript:alert(1)"],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'vbscript' => ['vbscript:msgbox(1)'],
            'protocol relative' => ['//evil.example.com/'],
            'backslash' => ['/\\evil.example.com/'],
            'relative path' => ['checkout/cart'],
            'scheme without host' => ['https:/evil'],
            'ftp' => ['ftp://example.com/'],
        ];
    }
}
