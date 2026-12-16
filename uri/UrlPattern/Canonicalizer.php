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
use League\Uri\FeatureDetection;
use League\Uri\Idna\Error as IdnaError;
use League\Uri\Idna\Option as IdnaOption;
use League\Uri\UriScheme;

use function array_map;
use function array_pop;
use function array_slice;
use function bin2hex;
use function count;
use function ctype_digit;
use function ctype_xdigit;
use function dechex;
use function explode;
use function hexdec;
use function idn_to_ascii;
use function implode;
use function in_array;
use function ltrim;
use function octdec;
use function preg_match;
use function preg_quote;
use function preg_replace_callback;
use function rawurldecode;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpbrk;
use function strtolower;
use function strtoupper;
use function substr;

use const INTL_IDNA_VARIANT_UTS46;

/**
 * The URLPattern encoding callbacks.
 *
 * Each callback implements the WHATWG URL parser state the URLPattern
 * specification runs against a dummy URL, without relying on a WHATWG URL
 * implementation being available.
 *
 * @see https://urlpattern.spec.whatwg.org/#canon-encoding-callbacks
 *
 * @internal
 */
final class Canonicalizer
{
    /** @see https://url.spec.whatwg.org/#fragment-percent-encode-set */
    private const FRAGMENT_SET = ' "<>`';
    /** @see https://url.spec.whatwg.org/#query-percent-encode-set */
    private const QUERY_SET = ' "#<>';
    /** @see https://url.spec.whatwg.org/#special-query-percent-encode-set */
    private const SPECIAL_QUERY_SET = self::QUERY_SET."'";
    /** @see https://url.spec.whatwg.org/#path-percent-encode-set */
    private const PATH_SET = self::QUERY_SET.'?^`{}';
    /** @see https://url.spec.whatwg.org/#userinfo-percent-encode-set */
    private const USERINFO_SET = self::PATH_SET.'/:;=@[\\]|';

    /** @see https://url.spec.whatwg.org/#forbidden-host-code-point */
    private const FORBIDDEN_HOST_CODE_POINTS = "\x00\t\n\r #/:<>?@[\\]^|";
    /** @see https://url.spec.whatwg.org/#forbidden-domain-code-point */
    private const REGEXP_FORBIDDEN_DOMAIN_CODE_POINTS = '/[\x00-\x20#\/:<>?@\[\\\\\]^|%\x7F]/';

    /** IDNA errors ignored by the WHATWG "domain to ASCII" algorithm (CheckHyphens and VerifyDnsLength are false). */
    private const IGNORED_IDNA_ERRORS = [
        IdnaError::EMPTY_LABEL,
        IdnaError::LABEL_TOO_LONG,
        IdnaError::DOMAIN_NAME_TOO_LONG,
        IdnaError::LEADING_HYPHEN,
        IdnaError::TRAILING_HYPHEN,
        IdnaError::HYPHEN_3_4,
    ];

    public static function isSpecialScheme(string $scheme): bool
    {
        return UriScheme::tryFrom($scheme)?->isWhatWgSpecial() ?? false;
    }

    /**
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-a-protocol
     *
     * @throws SyntaxError
     */
    public static function protocol(string $value): string
    {
        return match (true) {
            '' === $value => '',
            1 === preg_match('/^[A-Za-z][-+.A-Za-z0-9]*$/', $value) => strtolower($value),
            default => throw new SyntaxError('Invalid protocol "'.$value.'".'),
        };
    }

    /**
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-a-username
     * @see https://url.spec.whatwg.org/#set-the-username
     */
    public static function username(string $value): string
    {
        return self::percentEncode($value, self::USERINFO_SET);
    }

    /**
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-a-password
     * @see https://url.spec.whatwg.org/#set-the-password
     */
    public static function password(string $value): string
    {
        return self::percentEncode($value, self::USERINFO_SET);
    }

    /**
     * Runs the URL parser hostname state with a state override.
     *
     * Without a protocol the hostname is parsed as a special URL hostname.
     *
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-a-hostname
     * @see https://url.spec.whatwg.org/#hostname-state
     *
     * @throws SyntaxError
     */
    public static function hostname(string $value, ?string $protocol = null): string
    {
        if ('' === $value) {
            return '';
        }

        $isSpecial = null === $protocol || '' === $protocol || self::isSpecialScheme($protocol);
        $value = self::removeTabAndNewline($value);
        $buffer = '';
        $insideBrackets = false;
        $length = strlen($value);
        for ($index = 0; $index < $length; ++$index) {
            $char = $value[$index];
            if (':' === $char && !$insideBrackets) {
                throw new SyntaxError('Invalid hostname "'.$value.'": a port can not be set with the hostname.');
            }

            if ('/' === $char || '?' === $char || '#' === $char || ($isSpecial && '\\' === $char)) {
                break;
            }

            $insideBrackets = match ($char) {
                '[' => true,
                ']' => false,
                default => $insideBrackets,
            };

            $buffer .= $char;
        }

        if ('' === $buffer) {
            !$isSpecial || throw new SyntaxError('Invalid hostname "'.$value.'": the hostname can not be empty.');

            return '';
        }

        return self::host($buffer, !$isSpecial);
    }

    /**
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-an-ipv6-hostname
     *
     * @throws SyntaxError
     */
    public static function ipv6Hostname(string $value): string
    {
        1 === preg_match('/^[0-9A-Fa-f\[\]:]*$/', $value) || throw new SyntaxError('Invalid IPv6 hostname "'.$value.'".');

        return strtolower($value);
    }

    /**
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-a-port
     *
     * @throws SyntaxError
     */
    public static function port(string $value, ?string $protocol = null): string
    {
        if ('' === $value) {
            return '';
        }

        $value = self::removeTabAndNewline($value);
        1 === preg_match('/^(?<port>\d+)/', $value, $matches) || throw new SyntaxError('Invalid port "'.$value.'".');
        $port = ltrim($matches['port'], '0');
        $port = '' === $port ? '0' : $port;
        (strlen($port) <= 5 && (int) $port <= 65535) || throw new SyntaxError('Invalid port "'.$value.'".');

        if (null !== $protocol && UriScheme::tryFrom($protocol)?->port() === (int) $port) {
            return '';
        }

        return $port;
    }

    /**
     * Runs the URL parser path start state with a state override on a non-special URL.
     *
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-a-pathname
     * @see https://url.spec.whatwg.org/#path-state
     */
    public static function pathname(string $value): string
    {
        if ('' === $value) {
            return '';
        }

        $leadingSlash = str_starts_with($value, '/');
        $segments = explode('/', self::removeTabAndNewline($leadingSlash ? $value : '/-'.$value));
        $lastIndex = count($segments) - 1;
        $path = [];
        foreach (array_slice($segments, 1, null, true) as $index => $segment) {
            $isLast = $lastIndex === $index;
            if (self::isDoubleDotSegment($segment)) {
                array_pop($path);
                if ($isLast) {
                    $path[] = '';
                }

                continue;
            }

            if (self::isSingleDotSegment($segment)) {
                if ($isLast) {
                    $path[] = '';
                }

                continue;
            }

            $path[] = self::percentEncode($segment, self::PATH_SET);
        }

        $result = '/'.implode('/', $path);

        return $leadingSlash ? $result : substr($result, 2);
    }

    /**
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-an-opaque-pathname
     */
    public static function opaquePathname(string $value): string
    {
        return self::percentEncode(self::removeTabAndNewline($value), '');
    }

    /**
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-a-search
     * @see https://url.spec.whatwg.org/#query-state
     */
    public static function search(string $value, ?string $protocol = null): string
    {
        return self::percentEncode(
            self::removeTabAndNewline($value),
            null !== $protocol && self::isSpecialScheme($protocol) ? self::SPECIAL_QUERY_SET : self::QUERY_SET
        );
    }

    /**
     * @see https://urlpattern.spec.whatwg.org/#canonicalize-a-hash
     * @see https://url.spec.whatwg.org/#fragment-state
     */
    public static function hash(string $value): string
    {
        return self::percentEncode(self::removeTabAndNewline($value), self::FRAGMENT_SET);
    }

    /**
     * @see https://url.spec.whatwg.org/#concept-host-parser
     *
     * @throws SyntaxError
     */
    private static function host(string $input, bool $isOpaque): string
    {
        if (str_starts_with($input, '[')) {
            str_ends_with($input, ']') || throw new SyntaxError('Invalid IPv6 hostname "'.$input.'".');

            return '['.self::serializeIpv6(self::parseIpv6(substr($input, 1, -1))).']';
        }

        if ($isOpaque) {
            false === strpbrk($input, self::FORBIDDEN_HOST_CODE_POINTS) || throw new SyntaxError('Invalid hostname "'.$input.'": it contains a forbidden host code point.');

            return self::percentEncode($input, '');
        }

        $asciiDomain = self::domainToAscii(rawurldecode($input));
        if (!self::endsInANumber($asciiDomain)) {
            return $asciiDomain;
        }

        $ipv4 = self::parseIpv4($asciiDomain);

        return implode('.', [$ipv4 >> 24, ($ipv4 >> 16) & 0xFF, ($ipv4 >> 8) & 0xFF, $ipv4 & 0xFF]);
    }

    /**
     * @see https://url.spec.whatwg.org/#concept-domain-to-ascii
     *
     * @throws SyntaxError
     */
    private static function domainToAscii(string $domain): string
    {
        1 === preg_match('//u', $domain) || throw new SyntaxError('Invalid hostname "'.$domain.'": it is not valid UTF-8.');

        $result = strtolower($domain);
        if (1 === preg_match('/[^\x00-\x7F]/', $domain) || 1 === preg_match('/(^|\.)xn--/', $result)) {
            FeatureDetection::supportsIdn();
            $options = IdnaOption::new()->nonTransitionalToAscii()->checkBidi()->checkContextJ();
            $result = idn_to_ascii($domain, $options->toBytes(), INTL_IDNA_VARIANT_UTS46, $info);
            $errors = $info['errors'] ?? 0;
            foreach (self::IGNORED_IDNA_ERRORS as $ignored) {
                $errors &= ~$ignored->value;
            }

            (0 === $errors && '' !== ($info['result'] ?? '')) || throw new SyntaxError('Invalid hostname "'.$domain.'": it can not be converted to ASCII.');
            $result = $info['result'];
        }

        1 !== preg_match(self::REGEXP_FORBIDDEN_DOMAIN_CODE_POINTS, $result) || throw new SyntaxError('Invalid hostname "'.$domain.'": it contains a forbidden domain code point.');

        return $result;
    }

    /**
     * @see https://url.spec.whatwg.org/#ends-in-a-number-checker
     */
    private static function endsInANumber(string $domain): bool
    {
        $parts = explode('.', $domain);
        if ('' === $parts[count($parts) - 1]) {
            if (1 === count($parts)) {
                return false;
            }

            array_pop($parts);
        }

        $last = $parts[count($parts) - 1];

        return ('' !== $last && ctype_digit($last)) || null !== self::parseIpv4Number($last);
    }

    /**
     * @see https://url.spec.whatwg.org/#concept-ipv4-parser
     *
     * @throws SyntaxError
     */
    private static function parseIpv4(string $input): int
    {
        $parts = explode('.', $input);
        if ('' === $parts[count($parts) - 1] && 1 < count($parts)) {
            array_pop($parts);
        }

        4 >= count($parts) || throw new SyntaxError('Invalid IPv4 hostname "'.$input.'".');

        $numbers = [];
        foreach ($parts as $part) {
            $numbers[] = self::parseIpv4Number($part) ?? throw new SyntaxError('Invalid IPv4 hostname "'.$input.'".');
        }

        $last = array_pop($numbers);
        $ipv4 = 0;
        foreach ($numbers as $index => $number) {
            255 >= $number || throw new SyntaxError('Invalid IPv4 hostname "'.$input.'".');
            $ipv4 += $number << (8 * (3 - $index));
        }

        $last < 256 ** (4 - count($numbers)) || throw new SyntaxError('Invalid IPv4 hostname "'.$input.'".');

        return $ipv4 + $last;
    }

    /**
     * Returns null on failure; numbers above 2^32 are capped since they always fail the IPv4 parser.
     *
     * @see https://url.spec.whatwg.org/#ipv4-number-parser
     */
    private static function parseIpv4Number(string $input): ?int
    {
        if ('' === $input) {
            return null;
        }

        [$digits, $radix] = match (true) {
            str_starts_with($input, '0x'), str_starts_with($input, '0X') => [substr($input, 2), 16],
            1 < strlen($input) && str_starts_with($input, '0') => [substr($input, 1), 8],
            default => [$input, 10],
        };

        if ('' === $digits) {
            return 0;
        }

        $isValid = match ($radix) {
            16 => ctype_xdigit($digits),
            8 => 1 === preg_match('/^[0-7]+$/', $digits),
            default => ctype_digit($digits),
        };

        if (!$isValid) {
            return null;
        }

        $digits = ltrim($digits, '0');
        if (strlen($digits) > ['16' => 9, '8' => 12, '10' => 11][(string) $radix]) {
            return 1 << 33;
        }

        return match ($radix) {
            16 => (int) hexdec('0'.$digits),
            8 => (int) octdec('0'.$digits),
            default => (int) ('0'.$digits),
        };
    }

    /**
     * @see https://url.spec.whatwg.org/#concept-ipv6-parser
     *
     * @throws SyntaxError
     *
     * @return array<int, int>
     */
    private static function parseIpv6(string $input): array
    {
        $fail = static fn (): SyntaxError => new SyntaxError('Invalid IPv6 hostname "['.$input.']".');
        $address = [0, 0, 0, 0, 0, 0, 0, 0];
        $pieceIndex = 0;
        $compress = null;
        $pointer = 0;
        $length = strlen($input);
        $char = static fn (int $at): ?string => $at < $length ? $input[$at] : null;

        if (':' === $char($pointer)) {
            ':' === $char($pointer + 1) || throw $fail();
            $pointer += 2;
            $compress = ++$pieceIndex;
        }

        while (null !== $char($pointer)) {
            8 !== $pieceIndex || throw $fail();
            if (':' === $char($pointer)) {
                null === $compress || throw $fail();
                ++$pointer;
                $compress = ++$pieceIndex;

                continue;
            }

            $value = 0;
            $hexLength = 0;
            while ($hexLength < 4 && null !== ($c = $char($pointer)) && ctype_xdigit($c)) {
                $value = $value * 0x10 + (int) hexdec($c);
                ++$pointer;
                ++$hexLength;
            }

            if ('.' === $char($pointer)) {
                0 !== $hexLength || throw $fail();
                $pointer -= $hexLength;
                6 >= $pieceIndex || throw $fail();
                $numbersSeen = 0;
                while (null !== $char($pointer)) {
                    if (0 < $numbersSeen) {
                        ('.' === $char($pointer) && $numbersSeen < 4) || throw $fail();
                        ++$pointer;
                    }

                    null !== ($c = $char($pointer)) && ctype_digit($c) || throw $fail();
                    $ipv4Piece = (int) $c;
                    ++$pointer;
                    while (null !== ($c = $char($pointer)) && ctype_digit($c)) {
                        0 !== $ipv4Piece || throw $fail();
                        $ipv4Piece = $ipv4Piece * 10 + (int) $c;
                        255 >= $ipv4Piece || throw $fail();
                        ++$pointer;
                    }

                    $address[$pieceIndex] = $address[$pieceIndex] * 0x100 + $ipv4Piece;
                    ++$numbersSeen;
                    if (2 === $numbersSeen || 4 === $numbersSeen) {
                        ++$pieceIndex;
                    }
                }

                4 === $numbersSeen || throw $fail();

                break;
            }

            if (':' === $char($pointer)) {
                ++$pointer;
                null !== $char($pointer) || throw $fail();
            } elseif (null !== $char($pointer)) {
                throw $fail();
            }

            $address[$pieceIndex] = $value;
            ++$pieceIndex;
        }

        if (null !== $compress) {
            $swaps = $pieceIndex - $compress;
            $pieceIndex = 7;
            while (0 !== $pieceIndex && 0 < $swaps) {
                [$address[$pieceIndex], $address[$compress + $swaps - 1]] = [$address[$compress + $swaps - 1], $address[$pieceIndex]];
                --$pieceIndex;
                --$swaps;
            }
        } elseif (8 !== $pieceIndex) {
            throw $fail();
        }

        return $address;
    }

    /**
     * @see https://url.spec.whatwg.org/#concept-ipv6-serializer
     *
     * @param array<int, int> $address
     */
    private static function serializeIpv6(array $address): string
    {
        $compress = null;
        $longest = 1;
        for ($index = 0; $index < 8; ++$index) {
            $length = 0;
            while ($index + $length < 8 && 0 === $address[$index + $length]) {
                ++$length;
            }

            if ($length > $longest) {
                $longest = $length;
                $compress = $index;
            }
        }

        if (null === $compress) {
            return implode(':', array_map(dechex(...), $address));
        }

        return implode(':', array_map(dechex(...), array_slice($address, 0, $compress)))
            .'::'
            .implode(':', array_map(dechex(...), array_slice($address, $compress + $longest)));
    }

    /**
     * Percent-encodes C0 controls, non-ASCII bytes and the characters in the given set.
     *
     * @see https://url.spec.whatwg.org/#c0-control-percent-encode-set
     */
    private static function percentEncode(string $value, string $set): string
    {
        return (string) preg_replace_callback(
            '' === $set ? '/[^\x20-\x7E]/' : '/[^\x20-\x7E]|['.preg_quote($set, '/').']/',
            static fn (array $matches): string => '%'.strtoupper(bin2hex($matches[0])),
            $value
        );
    }

    private static function removeTabAndNewline(string $value): string
    {
        return str_replace(["\t", "\n", "\r"], '', $value);
    }

    /**
     * @see https://url.spec.whatwg.org/#single-dot-path-segment
     */
    private static function isSingleDotSegment(string $segment): bool
    {
        return '.' === $segment || '%2e' === strtolower($segment);
    }

    /**
     * @see https://url.spec.whatwg.org/#double-dot-path-segment
     */
    private static function isDoubleDotSegment(string $segment): bool
    {
        return in_array(strtolower($segment), ['..', '.%2e', '%2e.', '%2e%2e'], true);
    }
}
