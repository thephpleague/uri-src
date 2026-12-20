<?php

/**
 * League.Uri (https://uri.thephpleague.com)
 *
 * (c) Ignace Nyamagana Butera <nyamsprod@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace League\Uri\Polyfill\Whatwg;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Uri\InvalidUriException;
use Uri\UriComparisonMode;
use Uri\WhatWg\InvalidUrlException;
use Uri\WhatWg\Url;
use Uri\WhatWg\UrlValidationError;
use Uri\WhatWg\UrlValidationErrorType;

#[Group('uri-polyfill')]
final class UrlTest extends TestCase
{
    #[Test]
    public function it_will_fail_parse_an_invalid_url(): void
    {
        $errors = [];
        $url = Url::parse('invalid url', null, $errors);

        self::assertNull($url);
        self::assertNotEmpty($errors);
        self::assertInstanceOf(UrlValidationError::class, $errors[0]);
        self::assertSame(UrlValidationErrorType::MissingSchemeNonRelativeUrl, $errors[0]->type);
    }

    #[Test]
    public function it_will_return_null_on_invalid_url_parsing(): void
    {
        self::assertNull(Url::parse('/foo', Url::parse('mailto:example.com')));
    }

    #[Test]
    public function it_will_return_soft_errors_when_uri_is_parsed_with_errors(): void
    {
        $softErrors = [];
        $url = new Url(' https://example.org', null, $softErrors);

        self::assertSame('https://example.org/', $url->toAsciiString());
        self::assertNotEmpty($softErrors);
        self::assertInstanceOf(UrlValidationError::class, $softErrors[0]);
        self::assertSame(UrlValidationErrorType::InvalidUrlUnit, $softErrors[0]->type);
    }

    #[Test]
    public function it_will_resolve_an_uri(): void
    {
        $url = new Url('https://example.com');

        self::assertSame('https://example.com/', $url->toAsciiString());
        self::assertSame('https://example.com/foo', $url->resolve('/foo')->toAsciiString());
    }

    #[Test]
    public function it_can_retrieve_url_components(): void
    {
        $url = new Url('HTTPS://%61pple:p%61ss@ex%61mple.com:433/foob%61r?%61bc=%61bc#%61bc');

        self::assertSame('https', $url->getScheme());
        self::assertSame('%61pple', $url->getUsername());
        self::assertSame('p%61ss', $url->getPassword());
        self::assertSame('example.com', $url->getAsciiHost());
        self::assertSame('example.com', $url->getUnicodeHost());
        self::assertSame(433, $url->getPort());
        self::assertSame('/foob%61r', $url->getPath());
        self::assertSame('%61bc=%61bc', $url->getQuery());
        self::assertSame('%61bc', $url->getFragment());
    }

    #[Test]
    public function it_will_handle_idna_host(): void
    {
        $url = new Url('https://🐘.com');

        self::assertSame('xn--go8h.com', $url->getAsciiHost());
        self::assertSame('🐘.com', $url->getUnicodeHost());
    }

    #[Test]
    public function it_can_perform_normalization_on_parsing(): void
    {
        $url = new Url('https://[2001:0db8:0001:0000:0000:0ab9:C0A8:0102]/foo/bar%3Fbaz?foo=bar%26baz%3Dqux');

        self::assertSame('[2001:db8:1::ab9:c0a8:102]', $url->getAsciiHost());
        self::assertSame('/foo/bar%3Fbaz', $url->getPath());
        self::assertSame('foo=bar%26baz%3Dqux', $url->getQuery());
    }

    #[Test]
    public function it_fails_when_trying_to_update_an_invalid_host(): void
    {
        $this->expectException(InvalidUrlException::class);

        $url = new Url('https://example.com');
        $url->withHost('2001:db8:0:0:0:0:0:1');
    }

    #[Test]
    public function it_fails_when_trying_to_update_an_valid_host_on_a_opaque_url(): void
    {
        $url = new Url('mailto:toto@example.com');
        $urlbis = $url->withHost('example.com');

        self::assertSame($url->toAsciiString(), $urlbis->toAsciiString());
    }

    #[Test]
    public function it_fails_when_trying_to_update_an_invalid_scheme(): void
    {
        $this->expectException(InvalidUrlException::class);

        $url = new Url('mailto:toto@example.com');
        $url->withScheme('f__oo');
    }

    #[Test]
    public function it_succeed_when_updating_an_invalid_ipv4_host(): void
    {
        $invalidIpv4Host = '255.255.255.256';
        $url = new Url('scheme://host/path');
        $urlBis = $url->withHost($invalidIpv4Host);

        self::assertSame($invalidIpv4Host, $urlBis->getAsciiHost());
    }

    #[Test]
    public function it_will_percent_encode_characters(): void
    {
        $url = new Url('https://example.com');
        $newUrl = $url->withPath('/?#:');

        self::assertSame('/%3F%23:', $newUrl->getPath());
    }

    #[Test]
    public function it_will_accept_delimiters_with_withers(): void
    {
        $url = new Url('https://example.com/');
        $newUrl = $url
            ->withQuery('?foo')
            ->withFragment('#bar');

        self::assertSame('foo', $newUrl->getQuery());
        self::assertSame('bar', $newUrl->getFragment());
    }

    #[Test]
    public function it_can_recompose_the_uri(): void
    {
        $url = new Url('HTTPS://////EXAMPLE.com');

        self::assertSame('https://example.com/', $url->toAsciiString());

        $url = new Url('HTTPS://////你好你好.com');

        self::assertSame('https://xn--6qqa088eba.com/', $url->toAsciiString());
        self::assertSame('https://你好你好.com/', $url->toUnicodeString());

        $url = new Url('https://[0:0::1]/');

        self::assertSame('https://[::1]/', $url->toAsciiString());
    }

    #[Test]
    public function it_can_compare_url_for_equivalence(): void
    {
        $url = new Url('https:////example.COM/#fragment');

        self::assertTrue($url->equals(new Url('https://EXAMPLE.COM')));

        $url = new Url('https://example.com#foo');

        self::assertFalse($url->equals(new Url('https://example.com'), UriComparisonMode::IncludeFragment));
    }

    #[Test]
    public function it_can_be_serialized(): void
    {
        $url = new Url('HTTPS://example.com/foo/bar');

        self::assertSame('O:14:"Uri\WhatWg\Url":2:{i:0;a:1:{s:3:"uri";s:27:"https://example.com/foo/bar";}i:1;a:0:{}}', serialize($url));
    }

    #[Test]
    public function it_can_be_unserialized(): void
    {
        $url = unserialize('O:14:"Uri\WhatWg\Url":2:{i:0;a:1:{s:3:"uri";s:27:"https://example.com/foo/bar";}i:1;a:0:{}}');

        self::assertInstanceOf(Url::class, $url);
    }

    #[Test]
    public function it_can_exposed_its_components_for_debugging(): void
    {
        $url = new Url('https://example.com/foo/');

        self::assertSame([
            'scheme' => 'https',
            'username' => null,
            'password' => null,
            'host' => 'example.com',
            'port' => null,
            'path' => '/foo/',
            'query' => null,
            'fragment' => null,
        ], $url->__debugInfo());
    }

    #[Test]
    public function it_will_convert_to_unicode_the_host_in_the_uri_while_preserving_uri_construction(): void
    {
        $url = new Url('HTTPS://🐘.com:443/foo/../bar/./baz?#fragment');

        self::assertSame('https://xn--go8h.com/bar/baz?#fragment', $url->toAsciiString());
        self::assertSame('https://🐘.com/bar/baz?#fragment', $url->toUnicodeString());
    }

    #[Test]
    #[DataProvider('providesInvalidPort')]
    public function it_will_fail_to_update_with_an_invalid_port(int $port): void
    {
        $this->expectException(InvalidUrlException::class);

        (new Url('https://user:pass@example.com/foo/bar'))->withPort($port);
    }

    public static function providesInvalidPort(): iterable
    {
        yield 'Port is too high' => ['port' => 65536];
        yield 'Port is too low' => ['port' => -1];
    }

    #[Test]
    public function it_will_fail_to_update_with_an_invalid_host(): void
    {
        $this->expectException(InvalidUrlException::class);

        (new Url('https://user:pass@example.com/foo/bar'))->withHost('::1');
    }

    #[Test]
    public function it_will_handle_window_uri(): void
    {
        $url = new Url('FiLE:///c:/Users/JohnDoe/Documents/report.txt');

        self::assertSame('file', $url->getScheme());
        self::assertSame('', $url->getUnicodeHost(), 'the unicode host must be null');
        self::assertSame('', $url->getAsciiHost(), 'the ascii host must be null');
        self::assertNull($url->getPort(), 'the port must be null');
        self::assertNull($url->getFragment(), 'the fragment must be null');
        self::assertNull($url->getQuery(), 'the port must be null');
        self::assertSame('file:///c:/Users/JohnDoe/Documents/report.txt', $url->toUnicodeString());
        self::assertSame($url->toUnicodeString(), $url->toAsciiString());
    }

    #[Test]
    public function it_return_the_same_instance_if_nothing_is_changed(): void
    {
        $url = new Url('https://apple:pass@example.com:433/foobar?abc=abc#abc');
        $urlBis = $url
            ->withScheme('https:')
            ->withUsername('apple')
            ->withPassword('pass')
            ->withHost('example.com')
            ->withPort(433)
            ->withPath('/foobar')
            ->withQuery('?abc=abc')
            ->withFragment('#abc');

        self::assertTrue($urlBis->equals($url));
        self::assertSame($urlBis->toUnicodeString(), $url->toUnicodeString());
        self::assertSame($urlBis->toAsciiString(), $url->toAsciiString());
    }

    #[Test]
    public function it_will_return_soft_errors_when_uri_is_resolved_with_errors(): void
    {
        $softErrors = [];
        $url = new Url('ftp://example.com');
        $urlBis = $url->resolve('//user:p%61ss@example.org/💩', $softErrors);

        self::assertSame('ftp://user:p%61ss@example.org/%F0%9F%92%A9', $urlBis->toUnicodeString());
        self::assertNotEmpty($softErrors);
        self::assertInstanceOf(UrlValidationError::class, $softErrors[0]);
        self::assertSame(UrlValidationErrorType::InvalidCredentials, $softErrors[0]->type);
    }

    #[Test]
    public function it_can_update_the_password_separately(): void
    {
        $uri = new Url('https://user@example.com');
        $res = $uri->withPassword('password');

        self::assertSame('https://user:password@example.com/', $res->toAsciiString());
    }

    #[Test]
    public function it_can_update_the_username_separately(): void
    {
        $uri = new Url('https://:password@example.com');
        $res = $uri->withUsername('user');

        self::assertSame('https://user:password@example.com/', $res->toAsciiString());
    }

    #[Test]
    public function it_returns_a_singleton_error_instance(): void
    {
        try {
            new Url('https://example.com:99999');
        } catch (InvalidUriException $e) {
            self::assertInstanceOf(InvalidUrlException::class, $e);
            self::assertSame($e->errors[0]->type, UrlValidationErrorType::PortOutOfRange);
        }
    }

    #[Test]
    public function it_will_update_the_port_and_the_scheme(): void
    {
        $uri = new Url('https://example.com:432');
        $resScheme = $uri->withScheme('http')->withPort(8080);
        $resSchemeDot = $uri->withScheme('http:')->withPort(8080);
        $resSchemeDotSlashes = $uri->withScheme('HtTp://')->withPort(8080);

        self::assertSame('http', $resScheme->getScheme());
        self::assertSame(8080, $resScheme->getPort());
        self::assertTrue($resScheme->equals($resSchemeDot));
        self::assertTrue($resSchemeDot->equals($resSchemeDotSlashes));
    }

    public function test_it_will_return_the_host_correct_format(): void
    {
        $uri = new Url('https://bébé.be');

        self::assertSame('https://xn--bb-bjab.be/', $uri->toAsciiString());
        self::assertSame('https://bébé.be/', $uri->toUnicodeString());

        self::assertSame('xn--bb-bjab.be', $uri->getAsciiHost());
        self::assertSame('bébé.be', $uri->getUnicodeHost());

        $uri = new Url('https://xn--bb-bjab.be');

        self::assertSame('https://xn--bb-bjab.be/', $uri->toAsciiString());
        self::assertSame('https://bébé.be/', $uri->toUnicodeString());

        self::assertSame('xn--bb-bjab.be', $uri->getAsciiHost());
        self::assertSame('bébé.be', $uri->getUnicodeHost());
    }

    public function test_to_unicode_string_does_not_change_the_url(): void
    {
        $url = new Url('https://bébé.be/');
        $serialized = serialize($url);

        self::assertSame('https://bébé.be/', $url->toUnicodeString());
        self::assertSame($serialized, serialize($url));
        self::assertTrue($url->equals(new Url('https://bébé.be/')));

        $url = new Url('foo://EXAMPLE.com/');
        $url->toUnicodeString();

        self::assertSame('foo://EXAMPLE.com/path', $url->withPath('/path')->toAsciiString());
    }

    public function test_it_can_handle_null_bytes_in_fragment(): void
    {
        $url1 = new Url('https://example.com');
        $url2 = $url1->withFragment("frag\0ment");

        self::assertSame('frag%00ment', $url2->getFragment());
        self::assertSame('https://example.com/#frag%00ment', $url2->toAsciiString());
    }

    public function test_it_can_handle_null_bytes_in_query(): void
    {
        $url1 = new Url('https://example.com');
        $url2 = $url1->withQuery("f\0o=bar&baz=q\0x");

        self::assertSame('f%00o=bar&baz=q%00x', $url2->getQuery());
        self::assertSame('https://example.com/?f%00o=bar&baz=q%00x', $url2->toAsciiString());
    }

    public function test_it_can_handle_null_bytes_in_path(): void
    {
        $url1 = new Url('https://example.com');
        $url2 = $url1->withPath("/p\0th\0");

        self::assertSame('/p%00th%00', $url2->getPath());
        self::assertSame('https://example.com/p%00th%00', $url2->toAsciiString());
    }

    public function test_it_can_handle_null_bytes_in_password(): void
    {
        $url1 = new Url('https://example.com');
        $url2 = $url1->withPassword("pass\0word");

        self::assertSame('pass%00word', $url2->getPassword());
        self::assertSame('https://:pass%00word@example.com/', $url2->toAsciiString());
    }

    public function test_it_can_handle_null_bytes_in_username(): void
    {
        $url1 = new Url('https://example.com');
        $url2 = $url1->withUsername("usern\0me");

        self::assertSame('usern%00me', $url2->getUsername());
        self::assertSame('https://usern%00me@example.com/', $url2->toAsciiString());
    }

    public function test_it_cannot_handle_null_bytes_in_host(): void
    {
        $url1 = new Url('https://example.com');
        $this->expectException(InvalidUrlException::class);

        $url1->withHost("usern\0me");
    }

    public function test_it_cannot_handle_null_bytes_in_scheme(): void
    {
        $url1 = new Url('https://example.com');
        $this->expectException(InvalidUrlException::class);

        $url1->withScheme("usern\0me");
    }

    #[DataProvider('usernameAndPasswordProvider')]
    public function test_it_cast_username_and_password_on_presence(
        string $url,
        ?string $username,
        ?string $password,
    ): void {
        $url = new Url($url);
        self::assertSame($username, $url->getUsername());
        self::assertSame($password, $url->getPassword());
    }

    /**
     * @return iterable<non-empty-string, array{
     *     url: non-empty-string,
     *     username: ?string,
     *     password: ?string
     * }>
     */
    public static function usernameAndPasswordProvider(): iterable
    {
        yield 'only the username is present' => [
            'url' => 'https://user@github.com/',
            'username' => 'user',
            'password' => '',
        ];

        yield 'only the password is present' => [
            'url' => 'https://:password@github.com/',
            'username' => '',
            'password' => 'password',
        ];

        yield 'username and password are missing' => [
            'url' => 'https://@github.com/',
            'username' => null,
            'password' => null,
        ];

        yield 'username and password are present' => [
            'url' => 'https://username:password@github.com/',
            'username' => 'username',
            'password' => 'password',
        ];
    }

    #[DataProvider('hostCastingProvider')]
    public function test_it_cann_handle_correctly_host_issue_199(
        string $url,
        ?string $expectedAsciiHost,
        ?string $expectedUnicodeHost,
    ): void {
        $url = new Url($url);

        self::assertSame($expectedAsciiHost, $url->getAsciiHost());
        self::assertSame($expectedUnicodeHost, $url->getUnicodeHost());
    }

    public static function hostCastingProvider(): iterable
    {
        yield 'url without host' => [
            'url' => 'mailto:user@example.com',
            'expectedAsciiHost' => null,
            'expectedUnicodeHost' => null,
        ];

        yield 'url with host' => [
            'url' => 'https://example.com',
            'expectedAsciiHost' => 'example.com',
            'expectedUnicodeHost' => 'example.com',
        ];

        yield 'url with unicode host' => [
            'url' => 'https://bébé.be',
            'expectedAsciiHost' => 'xn--bb-bjab.be',
            'expectedUnicodeHost' => 'bébé.be',
        ];
    }

    #[DataProvider('providesUrlWithUserInfo')]
    public function test_it_can_change_the_url_scheme_with_unser_info_issue_204(
        string $url,
        string $scheme,
        string $expectedAsciiString,
    ): void {
        self::assertSame(
            $expectedAsciiString,
            (new Url($url))
                ->withScheme($scheme)
                ->toAsciiString()
        );
    }

    public static function providesUrlWithUserInfo(): iterable
    {
        yield 'url without userinfo' => [
            'url' => 'https://example.com/path',
            'scheme' => 'http',
            'expectedAsciiString' => 'http://example.com/path',
        ];
        /*
                yield 'url with username' => [
                    'url' => 'https://user@example.com/path',
                    'scheme' => 'http',
                    'expectedAsciiString' => 'http://user@example.com/path',
                ];

                yield 'url with username and password' => [
                    'url' => 'https://user:pass@example.com/path',
                    'scheme' => 'http',
                    'expectedAsciiString' => 'http://user:pass@example.com/path',
                ];
         */
    }

    public function test_getters_can_return_null_or_string_issue_205(): void
    {
        $url = new Url('https://example.com/?#');

        self::assertSame('', $url->getQuery());
        self::assertSame('', $url->getFragment());

        $url = new Url('https://example.com');

        self::assertNull($url->getQuery());
        self::assertNull($url->getFragment());
    }

    #[DataProvider('provide_base_urls_with_recoverable_errors')]
    public function test_parse_does_not_report_recoverable_errors_from_base_url(
        string $baseUrl,
    ): void {
        $base = new Url($baseUrl);
        $errors = [];
        $url = Url::parse('c', $base, $errors);

        self::assertNotNull($url);
        self::assertSame([], $errors);
    }

    #[DataProvider('provide_base_urls_with_recoverable_errors')]
    public function test_resolve_does_not_report_recoverable_errors_from_base_url_issue_206(
        string $baseUrl,
    ): void {
        $base = new Url($baseUrl);
        $errors = [];
        $base->resolve('c', $errors);

        self::assertSame([], $errors);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provide_base_urls_with_recoverable_errors(): iterable
    {
        yield 'invalid credentials' => [
            'https://user:pass@example.com/a/b',
        ];

        yield 'missing slashes' => [
            'https:example.org',
        ];

        yield 'domain encoded' => [
            'https://exam%70le.org',
        ];

        yield 'invalid IPv4 domain' => [
            'https://127.0.0.1./',
        ];

        yield 'invalid IPv4 domain; fewer parts' => [
            'https://1.2.3/',
        ];

        yield 'invalid IPv4 domain; using non decimal numbers' => [
            'https://127.0.0x0.1',
        ];

        yield 'invalid IPv4 domain; derived from non-ascii characters' => [
            'https://①.②.③.④',
        ];

        yield 'invalid IPv6 domain; fewer parts' => [
            'https://[::01]',
        ];

        yield 'invalid codepoint in the domain' => [
            ' https://example.org ',
        ];

        yield 'invalid scheme + authority' => [
            'file:c:/my-secret-folder',
        ];

        yield 'invalid special scheme character' => [
            "https://example.org\path\to\file",
        ];

        yield 'A file: URL’s host is a Windows drive letter.' => [
            'file://c:',
        ];
    }

    #[DataProvider('provideInvalidHost')]
    public function test_with_host_should_throw_with_a_hostname_including_the_port_issue_207(string $host): void
    {
        $url = new Url('https://example.com/path');

        $this->expectException(InvalidUrlException::class);

        $url->withHost($host);
    }

    public static function provideInvalidHost(): iterable
    {
        yield 'registered name with port' => [
            'host' => 'other.com:8080',
        ];

        yield 'IPv4 name with port' => [
            'host' => '127.0.0.1:8080',
        ];

        yield 'IPv6 name with port' => [
            'host' => '[::1]:8080',
        ];
    }

    public function test_with_port_does_not_throw_in_absence_of_host_issue_208(): void
    {
        $url = new Url('mailto:user@example.com');
        foreach ([65536, -1] as $port) {
            self::assertSame($url->toAsciiString(), $url->withPort($port)->toAsciiString());
        }
    }

    public function test_with_port_throws_in_presence_of_host_issue_208(): void
    {
        $url = new Url('http://example.com');
        foreach ([65536, -1] as $port) {
            $this->expectException(InvalidUrlException::class);
            $url->withPort($port);
        }
    }

    public function test_with_scheme_throws_with_emptu_string_issue_209(): void
    {
        $url = new Url('https://example.com/path');

        $this->expectException(InvalidUrlException::class);

        $url->withScheme('');
    }
}
