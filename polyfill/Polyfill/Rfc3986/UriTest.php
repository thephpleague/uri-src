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

namespace League\Uri\Polyfill;

use Error;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Uri\InvalidUriException;
use Uri\Rfc3986\Uri;
use Uri\UriComparisonMode;

#[Group('uri-polyfill')]
final class UriTest extends TestCase
{
    #[Test]
    public function it_can_parse_an_uri(): void
    {
        $uri = Uri::parse('http://example.com');

        self::assertInstanceOf(Uri::class, $uri);
        self::assertSame('http://example.com', $uri->toRawString());
        self::assertSame('http://example.com', $uri->toString());
    }

    #[Test]
    public function it_will_throw_an_error_if_the_instance_is_not_correctly_initialized(): void
    {
        if (PHP_VERSION_ID < 80500) {
            /** @var Uri $uri */
            $uri = (new ReflectionClass(Uri::class))->newInstanceWithoutConstructor();
            $this->expectException(Error::class);
            $uri->toRawString(); /* @phpstan-ignore-line */
        } else {
            self::markTestSkipped('This test requires PHP < 8.5');
        }
    }

    #[Test]
    public function it_will_throw_if_the_query_string_is_not_correctly_encoded(): void
    {
        $uri = new Uri('http://example.com');

        $this->expectException(InvalidUriException::class);
        $uri->withQuery('a[]=1');
    }

    #[Test]
    public function it_will_throw_if_the_path_string_is_not_correctly_encoded(): void
    {
        $uri = new Uri('http://example.com');

        $this->expectException(InvalidUriException::class);
        $uri->withPath('?#');
    }

    #[Test]
    public function it_will_throw_if_the_user_info_string_is_not_correctly_encoded(): void
    {
        $uri = new Uri('http://example.com');

        $this->expectException(InvalidUriException::class);
        $uri->withUserInfo('foo?:bar');
    }

    #[Test]
    public function it_will_throw_if_the_uri_can_not_be_parsed(): void
    {
        $this->expectException(InvalidUriException::class);

        new Uri(':/');
    }

    #[Test]
    public function it_will_return_null_if_the_uri_can_not_be_parsed(): void
    {
        self::assertNull(Uri::parse(':/'));
    }

    #[Test]
    public function it_will_throw_if_the_host_is_invalid(): void
    {
        $uri = new Uri('http://example.com');

        $this->expectException(InvalidUriException::class);
        $uri->withHost(':/');
    }

    #[Test]
    public function it_will_throw_if_the_port_is_invalid(): void
    {
        $uri = new Uri('http://example.com');

        $this->expectException(InvalidUriException::class);
        $uri->withPort(-1);
    }

    #[Test]
    public function it_will_throw_if_the_fragment_is_invalid(): void
    {
        $uri = new Uri('http://example.com');

        $this->expectException(InvalidUriException::class);
        $uri->withFragment('toto le héros');
    }

    #[Test]
    public function it_will_normalize_the_uri_according_to_rfc3986(): void
    {
        $uri = new Uri('https://[2001:0db8:0001:0000:0000:0ab9:C0A8:0102]/?foo=bar%26baz%3Dqux');

        self::assertSame('[2001:0db8:0001:0000:0000:0ab9:C0A8:0102]', $uri->getRawHost());
        self::assertSame('[2001:0db8:0001:0000:0000:0ab9:c0a8:0102]', $uri->getHost());

        self::assertSame('foo=bar%26baz%3Dqux', $uri->getQuery());
        self::assertSame('foo=bar%26baz%3Dqux', $uri->getRawQuery());

        self::assertSame('/', $uri->getRawPath());
        self::assertSame('/', $uri->getPath());
    }

    #[Test]
    public function it_exposes_raw_and_normalizes_uri_and_components(): void
    {
        $uri = new Uri('https://%61pple:p%61ss@b%C3%A9b%C3%A9.be:433/foob%61r?%61bc=%61bc#%61bc');

        self::assertSame('https', $uri->getRawScheme());
        self::assertSame('https', $uri->getScheme());

        self::assertSame('%61pple:p%61ss', $uri->getRawUserInfo());
        self::assertSame('apple:pass', $uri->getUserInfo());

        self::assertSame('%61pple', $uri->getRawUsername());
        self::assertSame('apple', $uri->getUsername());

        self::assertSame('p%61ss', $uri->getRawPassword());
        self::assertSame('pass', $uri->getPassword());

        self::assertSame('b%C3%A9b%C3%A9.be', $uri->getRawHost());
        self::assertSame('b%C3%A9b%C3%A9.be', $uri->getHost());

        self::assertSame(433, $uri->getPort());

        self::assertSame('/foob%61r', $uri->getRawPath());
        self::assertSame('/foobar', $uri->getPath());

        self::assertSame('%61bc=%61bc', $uri->getRawQuery());
        self::assertSame('abc=abc', $uri->getQuery());

        self::assertSame('%61bc', $uri->getRawFragment());
        self::assertSame('abc', $uri->getFragment());

        self::assertSame('https://%61pple:p%61ss@b%C3%A9b%C3%A9.be:433/foob%61r?%61bc=%61bc#%61bc', $uri->toRawString());
        self::assertSame('https://apple:pass@b%C3%A9b%C3%A9.be:433/foobar?abc=abc#abc', $uri->toString());
    }

    #[Test]
    public function it_will_normalize_uri(): void
    {
        $uri = new Uri('HTTPS://EXAMPLE.COM/foo/../bar/');

        self::assertSame('HTTPS', $uri->getRawScheme());
        self::assertSame('https', $uri->getScheme());

        self::assertSame('EXAMPLE.COM', $uri->getRawHost());
        self::assertSame('example.com', $uri->getHost());

        self::assertSame('/foo/../bar/', $uri->getRawPath());
        self::assertSame('/bar/', $uri->getPath());

        self::assertSame('HTTPS://EXAMPLE.COM/foo/../bar/', $uri->toRawString());
        self::assertSame('https://example.com/bar/', $uri->toString());
    }

    #[Test]
    public function it_will_normalize_percent_encoded_host_letters_to_lowercase(): void
    {
        $uri = new Uri('http://Ex%41mple.com/');

        self::assertSame('Ex%41mple.com', $uri->getRawHost());
        self::assertSame('example.com', $uri->getHost());
        self::assertSame('http://example.com/', $uri->toString());
        self::assertTrue($uri->equals(new Uri('http://example.com/')));
    }

    #[Test]
    public function it_can_be_unserialized(): void
    {
        $uri = new Uri('HTTPS://EXAMPLE.COM/foo/../bar/');
        /** @var Uri $uriB */
        $uriB = unserialize(serialize($uri));

        self::assertSame($uri->toRawString(), $uriB->toRawString());
        self::assertTrue($uriB->equals($uri));
    }

    #[Test]
    public function it_will_return_null_on_invalid_uri_parsing(): void
    {
        self::assertNull(Uri::parse('/foo', Uri::parse('/relative-uri')));
    }

    #[Test]
    public function it_can_be_check_for_equivalent(): void
    {
        $uri1 = new Uri('http://example.com#foobar');
        $uri2 = new Uri('http://example.com');

        self::assertTrue($uri1->equals($uri2));
        self::assertFalse($uri1->equals($uri2, UriComparisonMode::IncludeFragment));
    }

    #[Test]
    public function it_can_resolve_uri(): void
    {
        self::assertSame(
            'https://example.com/foo',
            (new Uri('https://example.com'))->resolve('/foo')->toString()
        );
    }

    #[Test]
    public function it_can_be_modified_using_its_components(): void
    {
        $uri = new Uri('https://%61pple:p%61ss@b%C3%A9b%C3%A9.be:433/foob%61r?%61bc=%61bc#%61bc');
        $uriBis = $uri
            ->withScheme('https')
            ->withUserInfo('apple:pass')
            ->withHost('b%C3%A9b%C3%A9.be')
            ->withPort(433)
            ->withPath('/foobar')
            ->withQuery('abc=abc')
            ->withFragment('abc');

        self::assertTrue($uriBis->equals($uri));
        self::assertNotSame($uri->toRawString(), $uriBis->toRawString());
        self::assertSame([
            'scheme' => 'https',
            'username' => 'apple',
            'password' => 'pass',
            'host' => 'b%C3%A9b%C3%A9.be',
            'port' => 433,
            'path' => '/foobar',
            'query' => 'abc=abc',
            'fragment' => 'abc',
        ], $uriBis->__debugInfo());
    }

    #[Test]
    public function it_can_normalize_uri(): void
    {
        $uri = new Uri('https://%61pple:p%61ss@ex%61mple.com:433/foob%61r?%61bc=%61bc#%61bc');

        self::assertSame('https://%61pple:p%61ss@ex%61mple.com:433/foob%61r?%61bc=%61bc#%61bc', $uri->toRawString());
        self::assertSame('https://apple:pass@example.com:433/foobar?abc=abc#abc', $uri->toString());
    }

    #[Test]
    public function it_will_use_the_punycode_form_on_host_normalization(): void
    {
        $uri = new Uri('https://www.b%C3%A9b%C3%A9.be#foobar');

        self::assertSame('www.b%C3%A9b%C3%A9.be', $uri->getRawHost());
        self::assertSame('www.b%C3%A9b%C3%A9.be', $uri->getHost());
    }

    #[Test]
    public function it_fails_to_parse_uri_with_invalid_characters(): void
    {
        $this->expectException(InvalidUriException::class);

        new Uri('https://www.bébé.be#foobar');
    }

    #[Test]
    public function it_can_update_the_uri_scheme(): void
    {
        $uri = new Uri('https://www.b%C3%A9b%C3%A9.be#foobar');
        $newUri = $uri->withScheme('FoO');

        self::assertSame('FoO', $newUri->getRawScheme());
        self::assertSame('foo', $newUri->getScheme());
    }

    #[Test]
    public function it_can_update_the_user_info_component(): void
    {
        $uri1 = new Uri('http://example.com#foobar');
        $uriWithUser = $uri1->withUserInfo('apple');

        self::assertSame('apple', $uriWithUser->getUserInfo());
        self::assertSame('apple', $uriWithUser->getUsername());
        self::assertSame('', $uriWithUser->getPassword());
        self::assertSame('', $uriWithUser->getRawPassword());

        $uriWithUserAndPassword = $uriWithUser->withUserInfo('banana:cream');
        self::assertSame('banana:cream', $uriWithUserAndPassword->getUserInfo());
        self::assertSame('banana', $uriWithUserAndPassword->getUsername());
        self::assertSame('cream', $uriWithUserAndPassword->getRawPassword());
        self::assertSame('cream', $uriWithUserAndPassword->getPassword());

        $uriStripped = $uriWithUserAndPassword->withUserInfo(null);
        self::assertTrue($uriStripped->equals($uri1));
        self::assertTrue($uriStripped->withUserInfo(null)->equals($uriStripped));
    }

    #[Test]
    public function it_can_normalize_ip_v6_host(): void
    {
        $uri = new Uri('https://[2001:0db8:0001:0000:0000:0ab9:C0A8:0102]/?foo=bar%26baz%3Dqux');

        self::assertSame(
            'https://[2001:0db8:0001:0000:0000:0ab9:c0a8:0102]/?foo=bar%26baz%3Dqux',
            $uri->toString()
        );
    }

    #[Test]
    public function it_updates_the_uri_if_the_path_is_relative_and_a_host_is_set(): void
    {
        self::assertSame(
            (new Uri('relative_path'))->withHost('host')->toString(),
            '//host/relative_path'
        );
    }

    #[Test]
    #[DataProvider('providesPathNormalizationTest')]
    public function it_should_enable_working_around_path_manipulation_on_uri_update(
        Uri $uri,
        string $path,
        string $expectedRawPath,
        string $expectedPath,
        string $expectedUriRawString,
        string $expectedUriString,
    ): void {
        $newUri = $uri->withPath($path);
        self::assertSame($expectedRawPath, $newUri->getRawPath());
        self::assertSame($expectedPath, $newUri->getPath());
        self::assertSame($expectedUriRawString, $newUri->toRawString());
        self::assertSame($expectedUriString, $newUri->toString());
    }

    public static function providesPathNormalizationTest(): iterable
    {
        yield 'changing with the same path' => [
            'uri' => new Uri('http://example.com/foo/bar'),
            'path' => '/foo/bar',
            'expectedRawPath' => '/foo/bar',
            'expectedPath' => '/foo/bar',
            'expectedUriRawString' => 'http://example.com/foo/bar',
            'expectedUriString' => 'http://example.com/foo/bar',
        ];

        yield 'changing with the a different absolute path' => [
            'uri' => new Uri('http://example.com/foo/bar'),
            'path' => '/bar/foo',
            'expectedRawPath' => '/bar/foo',
            'expectedPath' => '/bar/foo',
            'expectedUriRawString' => 'http://example.com/bar/foo',
            'expectedUriString' => 'http://example.com/bar/foo',
        ];

        yield 'changing a relative path with another relative path' => [
            'uri' => new Uri('foo/bar'),
            'path' => 'bar/foo',
            'expectedRawPath' => 'bar/foo',
            'expectedPath' => 'bar/foo',
            'expectedUriRawString' => 'bar/foo',
            'expectedUriString' => 'bar/foo',
        ];

        yield 'changing a relative path with no authority with a relative path' => [
            'uri' => new Uri('scheme:foo/bar'),
            'path' => 'bar/foo',
            'expectedRawPath' => 'bar/foo',
            'expectedPath' => 'bar/foo',
            'expectedUriRawString' => 'scheme:bar/foo',
            'expectedUriString' => 'scheme:bar/foo',
        ];

        yield 'adding a relative path on a URI without authority' => [
            'uri' => new Uri(''),
            'path' => 'bar/foo',
            'expectedRawPath' => 'bar/foo',
            'expectedPath' => 'bar/foo',
            'expectedUriRawString' => 'bar/foo',
            'expectedUriString' => 'bar/foo',
        ];

        yield 'adding a relative path on a URI with a scheme but without authority' => [
            'uri' => new Uri('scheme:foo'),
            'path' => 'bar/foo',
            'expectedRawPath' => 'bar/foo',
            'expectedPath' => 'bar/foo',
            'expectedUriRawString' => 'scheme:bar/foo',
            'expectedUriString' => 'scheme:bar/foo',
        ];

        yield 'adding a path with colon on an empty URI' => [
            'uri' => new Uri(''),
            'path' => ':/',
            'expectedRawPath' => './:/',
            'expectedPath' => './:/',
            'expectedUriRawString' => './:/',
            'expectedUriString' => './:/',
        ];

        yield 'replace a relative path with a double slash path on a URI without authority' => [
            'uri' => new Uri('foo/bar'),
            'path' => '//foo',
            'expectedRawPath' => '/.//foo',
            'expectedPath' => '/.//foo',
            'expectedUriRawString' => '/.//foo',
            'expectedUriString' => '/.//foo',
        ];

        yield 'adding an absolute double slash path on a scheme but authorityless URI' => [
            'uri' => new Uri('scheme:foo'),
            'path' => '//foo',
            'expectedRawPath' => '/.//foo',
            'expectedPath' => '/.//foo',
            'expectedUriRawString' => 'scheme:/.//foo',
            'expectedUriString' => 'scheme:/.//foo',
        ];

        yield 'adding a absolute double slash path without dot segment includedd but authorityless URI' => [
            'uri' => new Uri('scheme:foo'),
            'path' => '//foo/../bar/./baz',
            'expectedRawPath' => '/.//foo/../bar/./baz',
            'expectedPath' => '/.//bar/baz',
            'expectedUriRawString' => 'scheme:/.//foo/../bar/./baz',
            'expectedUriString' => 'scheme:/.//bar/baz',
        ];
    }

    #[Test]
    public function it_can_update_invalid_host_according_to_rfc3986(): void
    {
        $uri = (new Uri('/foo/bar'))->withHost('ex%61mple.com');
        self::assertSame('ex%61mple.com', $uri->getRawHost());
        self::assertSame('example.com', $uri->getHost());
    }

    #[Test]
    public function it_parses_an_uri_but_does_not_enforces_http_specific_validation(): void
    {
        self::assertSame(
            'https:example.com',
            (new Uri('example.com'))->withScheme('https')->toString()
        );
    }

    #[Test]
    public function it_fails_parsing_an_malformed_uri_with_invalid_query_encoding(): void
    {
        $this->expectException(InvalidUriException::class);

        new Uri('https://[2001:0db8:0001:0000:0000:0ab9:C0A8:0102]/?foo[]=1&foo[]=2');
    }

    #[Test]
    public function it_handles_differently_raw_and_normalized_components(): void
    {
        $uri = new Uri('https://[2001:0db8:0001:0000:0000:0ab9:C0A8:0102]/foo/bar%3Fbaz?foo=bar%26baz%3Dqux');

        self::assertSame('[2001:0db8:0001:0000:0000:0ab9:C0A8:0102]', $uri->getRawHost());
        self::assertSame('[2001:0db8:0001:0000:0000:0ab9:c0a8:0102]', $uri->getHost());
        self::assertSame('/foo/bar%3Fbaz', $uri->getRawPath());
        self::assertSame('/foo/bar%3Fbaz', $uri->getPath());
        self::assertSame('foo=bar%26baz%3Dqux', $uri->getRawQuery());
        self::assertSame('foo=bar%26baz%3Dqux', $uri->getQuery());
    }

    #[Test]
    public function it_will_convert_to_unicode_the_host_in_the_uri_while_preserving_uri_construction(): void
    {
        $uri = new Uri('HTTPS://ex%61mple.com:443/foo/../bar/./baz?#fragment');

        self::assertSame('HTTPS://ex%61mple.com:443/foo/../bar/./baz?#fragment', $uri->toRawString());
        self::assertSame('https://example.com:443/bar/baz?#fragment', $uri->toString());
    }

    public function test_constructor_error_handling(): void
    {
        $this->expectException(InvalidUriException::class);

        new Uri('foo', new Uri('bar'));
    }

    #[Test]
    public function it_does_resolve_uri_with_edge_case_path(): void
    {
        $input = 'boo:///../path?q';
        $normalized = 'boo:///path?q';

        $uri = new Uri($input);
        self::assertSame($input, $uri->toRawString());
        self::assertSame($normalized, $uri->toString());
    }

    #[Test]
    public function it_fails_modification_if_a_relative_path_is_given_to_an_uri_with_an_authority(): void
    {
        $uri = new Uri('scheme://host');
        $this->expectException(InvalidUriException::class);

        $uri->withPath('foo/bar');
    }

    #[Test]
    public function it_can_remove_the_path_of_an_uri_with_an_authority(): void
    {
        $uri = (new Uri('https://example.com/foo/bar?q#f'))->withPath('');

        self::assertSame('', $uri->getRawPath());
        self::assertSame('https://example.com?q#f', $uri->toRawString());
        self::assertSame('https://example.com', (new Uri('https://example.com'))->withPath('')->toRawString());
    }

    #[Test]
    public function it_does_not_guarantee_roundtripping_on_modification_part_1(): void
    {
        $uri1 = new Uri('path1');
        $uri2 = $uri1->withHost('host');
        $uri2 = $uri2->withHost(null);

        self::assertSame('path1', $uri1->getRawPath());
        self::assertSame('/path1', $uri2->getRawPath());
        self::assertSame('/path1', $uri2->toRawString());
        self::assertSame('/path1', $uri2->getPath());
        self::assertSame('/path1', $uri2->toString());
    }

    #[Test]
    public function it_does_not_guarantee_roundtripping_on_modification_part_2(): void
    {
        $uri1 = new Uri('scheme:path1:');
        $uri2 = $uri1->withScheme(null);
        $uri2 = $uri2->withScheme('scheme');

        self::assertSame('scheme:path1:', $uri1->toRawString());
        self::assertSame('scheme:./path1:', $uri2->toRawString());
        self::assertSame('scheme:path1:', $uri2->toString());
    }

    #[Test]
    public function it_does_not_guarantee_roundtripping_on_modification_part_3(): void
    {
        $uri1 = new Uri('//host//path');
        $uri2 = $uri1->withHost(null);
        $uri2 = $uri2->withHost('host');

        self::assertSame('//host//path', $uri1->toRawString());
        self::assertSame('//host/.//path', $uri2->toRawString());
        self::assertSame('//host//path', $uri2->toString());
    }

    public function test_it_fails_using_exception_with_null_bytes(): void
    {
        $uri = new Uri('https://example.com');

        $this->expectException(InvalidUriException::class);
        $uri->resolve("/f\0o");
    }

    public function test_userinfo_password_is_always_set_when_userinfo_is_set(): void
    {
        $uri = new Uri('http://example.com#foobar');
        $uri1 = $uri->withUserInfo('appple');
        $uri2 = $uri1->withUserInfo(null);

        self::assertNull($uri->getPassword());
        self::assertSame('', $uri1->getPassword());
        self::assertNull($uri2->getPassword());
    }

    #[DataProvider('providesUriWithUserInfoAndPassword')]
    public function test_uri_is_not_affected_by_password_value(
        string $input,
        ?string $password,
        ?string $username
    ): void {
        $uri = new Uri($input);

        self::assertSame($password, $uri->getPassword());
        self::assertSame($password, $uri->__debugInfo()['password']);
        self::assertSame($username, $uri->getUsername());
        self::assertSame($username, $uri->__debugInfo()['username']);
        self::assertSame($input, $uri->toRawString());
        self::assertSame($input, $uri->toString());
    }

    public static function providesUriWithUserInfoAndPassword(): iterable
    {
        yield 'userinfo is missing' => [
            'input' => 'http://example.com#foobar',
            'password' => null,
            'username' => null,
        ];

        yield 'userinfo password is missing' => [
            'input' => 'http://user@example.com#foobar',
            'password' => '',
            'username' => 'user',
        ];

        yield 'userinfo user is missing' => [
            'input' => 'http://:password@example.com#foobar',
            'password' => 'password',
            'username' => '',
        ];

        yield 'userinfo all components are presents' => [
            'input' => 'http://user:password@example.com#foobar',
            'password' => 'password',
            'username' => 'user',
        ];
    }

    #[Test]
    public function test_user_credential_encoding(): void
    {
        $uri = new Uri('mysql://foo:bar%25bar@localhost/baz');

        self::assertSame('foo:bar%25bar', $uri->getRawUserInfo());
        self::assertSame('foo:bar%25bar', $uri->getUserInfo());
    }

    #[Test]
    public function test_uri_encoding_after_normalization(): void
    {
        $uri = new Uri('https://example.com/a%2Fb/%7Euser?x=%2F%3F%26%41#%2F');

        self::assertSame('/a%2Fb/~user', $uri->getPath());
        self::assertSame('x=%2F%3F%26A', $uri->getQuery());
        self::assertSame('%2F', $uri->getFragment());

        $uri = new Uri('index.php?route=%2Ftable%2Fsql');

        self::assertSame('route=%2Ftable%2Fsql', $uri->getQuery());
        self::assertSame('index.php?route=%2Ftable%2Fsql', $uri->toString());
    }

    public function test_uri_getter_preserved_reserved_chars_encoding_issue_210(): void
    {
        $uri = new Uri('http://example.com/%3A%40%21%24%26%27%28%29%2A%2B%2C%3B%3D?%3A%40%21%24%27%28%29#%3A%40%3F%26');

        self::assertSame('/%3A%40%21%24%26%27%28%29%2A%2B%2C%3B%3D', $uri->getRawPath());
        self::assertSame('%3A%40%21%24%27%28%29', $uri->getRawQuery());
        self::assertSame('%3A%40%3F%26', $uri->getRawFragment());
        self::assertSame('http://example.com/%3A%40%21%24%26%27%28%29%2A%2B%2C%3B%3D?%3A%40%21%24%27%28%29#%3A%40%3F%26', $uri->toRawString());

        self::assertSame('/%3A%40%21%24%26%27%28%29%2A%2B%2C%3B%3D', $uri->getPath());
        self::assertSame('%3A%40%21%24%27%28%29', $uri->getQuery());
        self::assertSame('%3A%40%3F%26', $uri->getFragment());
        self::assertSame('http://example.com/%3A%40%21%24%26%27%28%29%2A%2B%2C%3B%3D?%3A%40%21%24%27%28%29#%3A%40%3F%26', $uri->toString());
    }

    public function test_uri_avoid_double_decoding_encoding(): void
    {
        $raw = 'http://a/%2e%2e/%2541/';
        $normalized = 'http://a/%2541/';

        $uri = new Uri('http://a/%2e%2e/%2541/');
        self::assertSame($raw, $uri->toRawString());
        self::assertSame($normalized, $uri->toString());
    }

    public function test_resolved_encoded_dot_segments_issue_211(): void
    {
        $uri1 = new Uri('http://example.com/a/%2e%2E/b');

        self::assertSame('/a/%2e%2E/b', $uri1->getRawPath());
        self::assertSame('/b', $uri1->getPath());

        $uri2 = (new Uri('http://example.com/a/b/c'))->resolve('%2e%2e/g');

        self::assertSame('/a/b/%2e%2e/g', $uri2->getRawPath());
        self::assertSame('/a/g', $uri2->getPath());
    }

    public function test_uri_parsing_with_path_prefixed_with_colon_issue_213(): void
    {
        self::assertNull(Uri::parse(':b'));
    }

    public function test_uri_prepend_when_authority_is_missing_issue_214(): void
    {
        $uri = (new Uri('mailto:user@example.com'))->withPath('a:b');

        self::assertSame('a:b', $uri->getRawPath());
        self::assertSame('a:b', $uri->getPath());

        self::assertSame('mailto:a:b', $uri->toRawString());
        self::assertSame('mailto:a:b', $uri->toString());
    }

    #[DataProvider('providesValidQueryCharacters')]
    public function test_uri_reject_valid_query_characters_issue_229(string $uri, string $query): void
    {
        $uri = Uri::parse($uri);

        self::assertInstanceOf(Uri::class, $uri);
        self::assertSame($query, $uri->getRawQuery());
    }

    public static function providesValidQueryCharacters(): iterable
    {
        yield 'query containing a `:` character' => [
            'uri' => 'https://example.com/?next=https://example.org/',
            'query' => 'next=https://example.org/',
        ];

        yield 'query containing a `@` character' => [
            'uri' => 'https://example.com/?email=a@example.org',
            'query' => 'email=a@example.org',
        ];
    }

    #[DataProvider('providesInvalidReferences')]
    public function test_resolving_an_invalid_reference_fails_issue_240(string $reference): void
    {
        $baseUri = new Uri('http://example.com/a/b');

        self::assertNull(Uri::parse($reference));
        self::assertNull(Uri::parse($reference, $baseUri));

        $this->expectException(InvalidUriException::class);

        $baseUri->resolve($reference);
    }

    public static function providesInvalidReferences(): iterable
    {
        yield 'colon only' => ['reference' => ':'];
        yield 'colon as the first character of the first segment' => ['reference' => ':foo/bar'];
        yield 'invalid scheme' => ['reference' => '1a:b'];
        yield 'colon in the first segment before the query' => ['reference' => '::1?foo=bar'];
    }

    #[DataProvider('providesReferencesWithColon')]
    public function test_resolving_a_reference_with_a_colon_issue_240(string $reference, string $expected): void
    {
        self::assertSame($expected, (new Uri('http://example.com/a/b'))->resolve($reference)->toRawString());
    }

    public static function providesReferencesWithColon(): iterable
    {
        yield 'colon after the first segment' => ['reference' => 'foo/b:ar', 'expected' => 'http://example.com/a/foo/b:ar'];
        yield 'dot segment before the colon' => ['reference' => './:', 'expected' => 'http://example.com/a/:'];
        yield 'absolute path' => ['reference' => '/:', 'expected' => 'http://example.com/:'];
        yield 'colon in the query' => ['reference' => '?:', 'expected' => 'http://example.com/a/b?:'];
        yield 'colon in the fragment' => ['reference' => '#:', 'expected' => 'http://example.com/a/b#:'];
    }
}
