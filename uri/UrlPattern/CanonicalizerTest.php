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

namespace League\Uri\UrlPattern;

use League\Uri\Exceptions\SyntaxError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Canonicalizer::class)]
final class CanonicalizerTest extends TestCase
{
    #[Test]
    #[DataProvider('provideProtocols')]
    public function it_canonicalizes_a_protocol(string $value, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::protocol($value));
    }

    public static function provideProtocols(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'lowercased' => ['HTTP', 'http'];
        yield 'with allowed symbols' => ['git+ssh.v-1', 'git+ssh.v-1'];
    }

    #[Test]
    #[DataProvider('provideInvalidProtocols')]
    public function it_rejects_an_invalid_protocol(string $value): void
    {
        $this->expectException(SyntaxError::class);

        Canonicalizer::protocol($value);
    }

    public static function provideInvalidProtocols(): iterable
    {
        yield 'starts with a digit' => ['1http'];
        yield 'contains a space' => ['ht tp'];
        yield 'contains the delimiter' => ['http:'];
    }

    #[Test]
    #[DataProvider('provideUserInfo')]
    public function it_canonicalizes_the_username_and_the_password(string $value, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::username($value));
        self::assertSame($expected, Canonicalizer::password($value));
    }

    public static function provideUserInfo(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'unreserved and sub-delimiters are kept' => ['user~!$&\'()*+,-._', 'user~!$&\'()*+,-._'];
        yield 'userinfo percent-encode set' => [' "#<>?^`{}/:;=@[\\]|', '%20%22%23%3C%3E%3F%5E%60%7B%7D%2F%3A%3B%3D%40%5B%5C%5D%7C'];
        yield 'non ASCII characters' => ['ü', '%C3%BC'];
        yield 'tab and newline are encoded, not removed' => ["a\tb\n", 'a%09b%0A'];
        yield 'percent-encoded sequences are kept' => ['a%20b', 'a%20b'];
    }

    #[Test]
    #[DataProvider('provideSpecialHostnames')]
    public function it_canonicalizes_a_special_hostname(string $value, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::hostname($value));
        self::assertSame($expected, Canonicalizer::hostname($value, ''));
        self::assertSame($expected, Canonicalizer::hostname($value, 'https'));
    }

    public static function provideSpecialHostnames(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'lowercased' => ['EXAMPLE.com', 'example.com'];
        yield 'percent-decoded then lowercased' => ['a%41b', 'aab'];
        yield 'tab and newline are removed' => ["a\tb\n", 'ab'];
        yield 'stops at a path delimiter' => ['a/b', 'a'];
        yield 'stops at a query delimiter' => ['a?b', 'a'];
        yield 'stops at a fragment delimiter' => ['a#b', 'a'];
        yield 'stops at a backslash' => ['a\\b', 'a'];
        yield 'allowed symbols are kept' => ['a*b{c}"\'!$&()+,;=`~_', 'a*b{c}"\'!$&()+,;=`~_'];
        yield 'hyphens are not checked' => ['-foo-', '-foo-'];
        yield 'empty labels are allowed' => ['a..b.', 'a..b.'];
        yield 'IPv4 dotted decimal' => ['192.168.1.1', '192.168.1.1'];
        yield 'IPv4 with a trailing dot' => ['1.2.3.4.', '1.2.3.4'];
        yield 'IPv4 short form' => ['127.1', '127.0.0.1'];
        yield 'IPv4 hexadecimal' => ['0x7f.0.0.1', '127.0.0.1'];
        yield 'IPv4 octal' => ['0300.0250.1.1', '192.168.1.1'];
        yield 'IPv4 as a single number' => ['4294967295', '255.255.255.255'];
        yield 'IPv4 empty hexadecimal number' => ['0x', '0.0.0.0'];
        yield 'IPv4 uppercase hexadecimal prefix' => ['0XFF.1', '255.0.0.1'];
        yield 'IPv6 is compressed' => ['[0:0::1]', '[::1]'];
        yield 'IPv6 is lowercased' => ['[::ABCD]', '[::abcd]'];
        yield 'IPv6 unspecified address' => ['[0:0:0:0:0:0:0:0]', '[::]'];
        yield 'IPv6 without zeros' => ['[1:2:3:4:5:6:7:8]', '[1:2:3:4:5:6:7:8]'];
        yield 'IPv6 single zero is not compressed' => ['[1:0:3:4:5:6:7:8]', '[1:0:3:4:5:6:7:8]'];
        yield 'IPv6 compresses the first longest zero run' => ['[1:0:0:2:0:0:3:4]', '[1::2:0:0:3:4]'];
        yield 'IPv6 compresses the longest zero run' => ['[1:0:0:2:0:0:0:8]', '[1:0:0:2::8]'];
        yield 'IPv6 leading zeros are removed' => ['[0001:002::]', '[1:2::]'];
        yield 'IPv6 with an embedded IPv4' => ['[::ffff:127.0.0.1]', '[::ffff:7f00:1]'];
        yield 'IPv6 followed by a path' => ['[::1]/foo', '[::1]'];
    }

    #[Test]
    #[DataProvider('provideInvalidSpecialHostnames')]
    public function it_rejects_an_invalid_special_hostname(string $value): void
    {
        $this->expectException(SyntaxError::class);

        Canonicalizer::hostname($value, 'http');
    }

    public static function provideInvalidSpecialHostnames(): iterable
    {
        yield 'with a port' => ['a:b'];
        yield 'IPv6 with a port' => ['[::1]:80'];
        yield 'empty hostname before a path' => ['/foo'];
        yield 'space' => ['a b'];
        yield 'encoded space' => ['a%20b'];
        yield 'encoded slash' => ['a%2Fb'];
        yield 'encoded NULL' => ['x%00'];
        yield 'C0 control' => ["a\x01b"];
        yield 'DELETE' => ["a\x7Fb"];
        yield 'percent sign' => ['a%b'];
        yield 'less than' => ['a<b'];
        yield 'circumflex' => ['a^b'];
        yield 'vertical bar' => ['a|b'];
        yield 'at sign' => ['a@b'];
        yield 'opening bracket' => ['a[b'];
        yield 'closing bracket' => ['a]b'];
        yield 'invalid UTF-8' => ['%ff'];
        yield 'IPv4 with too many parts' => ['1.2.3.4.5'];
        yield 'IPv4 part out of range' => ['1.2.3.256'];
        yield 'IPv4 number out of range' => ['4294967296'];
        yield 'IPv4 huge hexadecimal number' => ['0xffffffffffffffffffffff'];
        yield 'IPv4 invalid octal number' => ['09.1'];
        yield 'IPv4 invalid non-final part' => ['foo.0x10'];
        yield 'IPv4 empty part' => ['1..2'];
        yield 'IPv6 not closed' => ['[::1'];
        yield 'IPv6 without brackets' => ['::1'];
        yield 'IPv6 with two compressions' => ['[1::2::3]'];
        yield 'IPv6 with too many pieces' => ['[1:2:3:4:5:6:7:8:9]'];
        yield 'IPv6 with too few pieces' => ['[1:2:3:4:5:6:7]'];
        yield 'IPv6 with a hextet too long' => ['[12345::]'];
        yield 'IPv6 with a single leading colon' => ['[:1:2:3:4:5:6:7]'];
        yield 'IPv6 with a trailing colon' => ['[1:2:3:4:5:6:7:]'];
        yield 'IPv6 with a short embedded IPv4' => ['[::1.2.3]'];
        yield 'IPv6 with an embedded IPv4 leading zero' => ['[::01.2.3.4]'];
        yield 'IPv6 with an embedded IPv4 out of range' => ['[::1.2.3.256]'];
        yield 'IPv6 with a zone identifier' => ['[fe80::1%25eth0]'];
        yield 'IPvFuture' => ['[v1.x]'];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('provideInternationalHostnames')]
    public function it_converts_an_international_hostname_to_ascii(string $value, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::hostname($value, 'http'));
    }

    public static function provideInternationalHostnames(): iterable
    {
        yield 'unicode label' => ['münchen.de', 'xn--mnchen-3ya.de'];
        yield 'non transitional processing' => ['faß.de', 'xn--fa-hia.de'];
        yield 'uppercase unicode label' => ['AÀ', 'xn--a-sfa'];
        yield 'emoji' => ['💩', 'xn--ls8h'];
        yield 'percent-encoded unicode label' => ['%f0%9f%92%a9', 'xn--ls8h'];
        yield 'ignored code point' => ["\u{AD}x", 'x'];
        yield 'valid punycode label' => ['xn--mnchen-3ya.de', 'xn--mnchen-3ya.de'];
        yield 'uppercase punycode label' => ['XN--LS8H', 'xn--ls8h'];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('provideInvalidInternationalHostnames')]
    public function it_rejects_an_invalid_international_hostname(string $value): void
    {
        $this->expectException(SyntaxError::class);

        Canonicalizer::hostname($value, 'http');
    }

    public static function provideInvalidInternationalHostnames(): iterable
    {
        yield 'empty punycode label' => ['xn--'];
        yield 'invalid punycode label' => ['xn--a'];
        yield 'bidi rule violation' => ['٠.com'];
        yield 'contextj rule violation' => ["a\u{200C}b"];
    }

    #[Test]
    #[DataProvider('provideOpaqueHostnames')]
    public function it_canonicalizes_an_opaque_hostname(string $value, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::hostname($value, 'foo'));
    }

    public static function provideOpaqueHostnames(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'case is preserved' => ['EXAMPLE.com', 'EXAMPLE.com'];
        yield 'unicode is percent-encoded' => ['münchen.de', 'm%C3%BCnchen.de'];
        yield 'C0 controls are percent-encoded' => ["a\x01b", 'a%01b'];
        yield 'percent-encoded sequences are kept' => ['a%20b%41', 'a%20b%41'];
        yield 'percent sign is kept' => ['a%b', 'a%b'];
        yield 'IPv4 is not parsed' => ['127.1', '127.1'];
        yield 'punycode is not validated' => ['xn--a', 'xn--a'];
        yield 'IPv6 is still parsed' => ['[0:0::1]', '[::1]'];
        yield 'tab and newline are removed' => ["a\tb\n", 'ab'];
        yield 'stops at a path delimiter' => ['a/b', 'a'];
        yield 'empty hostname before a path' => ['/foo', ''];
    }

    #[Test]
    #[DataProvider('provideInvalidOpaqueHostnames')]
    public function it_rejects_an_invalid_opaque_hostname(string $value): void
    {
        $this->expectException(SyntaxError::class);

        Canonicalizer::hostname($value, 'foo');
    }

    public static function provideInvalidOpaqueHostnames(): iterable
    {
        yield 'with a port' => ['a:b'];
        yield 'backslash' => ['a\\b'];
        yield 'space' => ['a b'];
        yield 'less than' => ['a<b'];
        yield 'at sign' => ['a@b'];
        yield 'circumflex' => ['a^b'];
        yield 'NULL' => ["a\x00b"];
        yield 'IPv6 not closed' => ['[::1'];
    }

    #[Test]
    public function it_canonicalizes_an_ipv6_hostname_pattern(): void
    {
        self::assertSame('[::abcd]', Canonicalizer::ipv6Hostname('[::ABCD]'));
    }

    #[Test]
    public function it_rejects_an_invalid_ipv6_hostname_pattern(): void
    {
        $this->expectException(SyntaxError::class);

        Canonicalizer::ipv6Hostname('[::g]');
    }

    #[Test]
    #[DataProvider('providePorts')]
    public function it_canonicalizes_a_port(string $value, ?string $protocol, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::port($value, $protocol));
    }

    public static function providePorts(): iterable
    {
        yield 'empty' => ['', null, ''];
        yield 'port' => ['8080', null, '8080'];
        yield 'leading zeros are removed' => ['0080', null, '80'];
        yield 'zero' => ['000', null, '0'];
        yield 'maximum port' => ['65535', null, '65535'];
        yield 'tab and newline are removed' => ["8\t0\n", null, '80'];
        yield 'trailing characters are ignored' => ['80abc', null, '80'];
        yield 'default port is removed' => ['80', 'http', ''];
        yield 'default port with leading zeros is removed' => ['0443', 'https', ''];
        yield 'default port of another scheme is kept' => ['443', 'http', '443'];
        yield 'port of an unknown scheme is kept' => ['80', 'foo', '80'];
    }

    #[Test]
    #[DataProvider('provideInvalidPorts')]
    public function it_rejects_an_invalid_port(string $value): void
    {
        $this->expectException(SyntaxError::class);

        Canonicalizer::port($value);
    }

    public static function provideInvalidPorts(): iterable
    {
        yield 'not a number' => ['abc'];
        yield 'out of range' => ['65536'];
        yield 'too long' => ['100000'];
    }

    #[Test]
    #[DataProvider('providePathnames')]
    public function it_canonicalizes_a_pathname(string $value, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::pathname($value));
    }

    public static function providePathnames(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'root' => ['/', '/'];
        yield 'absolute path' => ['/foo/bar', '/foo/bar'];
        yield 'trailing slash' => ['/foo/', '/foo/'];
        yield 'empty segments are kept' => ['/a//b', '/a//b'];
        yield 'relative path' => ['foo/bar', 'foo/bar'];
        yield 'single dot segment' => ['/foo/./bar', '/foo/bar'];
        yield 'trailing single dot segment' => ['/foo/.', '/foo/'];
        yield 'encoded single dot segment' => ['/foo/%2E/bar', '/foo/bar'];
        yield 'double dot segment' => ['/foo/../bar', '/bar'];
        yield 'trailing double dot segment' => ['/foo/..', '/'];
        yield 'double dot segment above the root' => ['/../../a', '/a'];
        yield 'encoded double dot segments' => ['/a/b/.%2e/%2E./%2e%2E/c', '/c'];
        yield 'double dot segment in a relative path' => ['a/b/../c', 'a/c'];
        yield 'leading dot segments in a relative path are kept' => ['../a/./b', '../a/b'];
        // the spec prefixes a relative path with "/-": a double dot segment can remove that prefix segment
        yield 'double dot segment removing the first relative segment' => ['foo/../bar', 'ar'];
        yield 'dots inside a segment are kept' => ['/a.b/...', '/a.b/...'];
        yield 'path percent-encode set' => ['/ "#<>?^`{}', '/%20%22%23%3C%3E%3F%5E%60%7B%7D'];
        yield 'backslash is not a delimiter' => ['/a\\b', '/a\\b'];
        yield 'allowed symbols are kept' => ['/~@!$&\'()*+,;=:|[]', '/~@!$&\'()*+,;=:|[]'];
        yield 'non ASCII characters' => ['/ä', '/%C3%A4'];
        yield 'percent-encoded sequences are kept' => ['/a%2fb', '/a%2fb'];
        yield 'tab and newline are removed' => ["/a\tb\n", '/ab'];
    }

    #[Test]
    #[DataProvider('provideOpaquePathnames')]
    public function it_canonicalizes_an_opaque_pathname(string $value, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::opaquePathname($value));
    }

    public static function provideOpaquePathnames(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'printable ASCII is kept' => ['var x = {"a": 1};', 'var x = {"a": 1};'];
        yield 'dot segments are kept' => ['a/../b', 'a/../b'];
        yield 'C0 controls are percent-encoded' => ["a\x01b\x7F", 'a%01b%7F'];
        yield 'non ASCII characters' => ['ä', '%C3%A4'];
        yield 'tab and newline are removed' => ["a\tb\n", 'ab'];
    }

    #[Test]
    #[DataProvider('provideSearches')]
    public function it_canonicalizes_a_search(string $value, ?string $protocol, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::search($value, $protocol));
    }

    public static function provideSearches(): iterable
    {
        yield 'empty' => ['', null, ''];
        yield 'query string' => ['a=1&b=2', null, 'a=1&b=2'];
        yield 'query percent-encode set' => [' "#<>', null, '%20%22%23%3C%3E'];
        yield 'leading question mark is kept' => ['?a', null, '?a'];
        yield 'symbols outside the set are kept' => ['?/`{}^|\\', null, '?/`{}^|\\'];
        yield 'apostrophe is kept for a non special scheme' => ["a'b", 'foo', "a'b"];
        yield 'apostrophe is encoded for a special scheme' => ["a'b", 'https', 'a%27b'];
        yield 'non ASCII characters' => ['ä=ü', null, '%C3%A4=%C3%BC'];
        yield 'tab and newline are removed' => ["a\tb\n", null, 'ab'];
    }

    #[Test]
    #[DataProvider('provideHashes')]
    public function it_canonicalizes_a_hash(string $value, string $expected): void
    {
        self::assertSame($expected, Canonicalizer::hash($value));
    }

    public static function provideHashes(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'fragment' => ['section-1', 'section-1'];
        yield 'fragment percent-encode set' => [' "<>`', '%20%22%3C%3E%60'];
        yield 'leading hash and symbols are kept' => ['#a#b?/{}', '#a#b?/{}'];
        yield 'non ASCII characters' => ['ä', '%C3%A4'];
        yield 'tab and newline are removed' => ["a\tb\n", 'ab'];
    }

    #[Test]
    public function it_detects_special_schemes(): void
    {
        self::assertTrue(Canonicalizer::isSpecialScheme('https'));
        self::assertTrue(Canonicalizer::isSpecialScheme('ws'));
        self::assertFalse(Canonicalizer::isSpecialScheme('foo'));
        self::assertFalse(Canonicalizer::isSpecialScheme(''));
    }
}
