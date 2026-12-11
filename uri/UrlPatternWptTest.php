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

namespace League\Uri;

use League\Uri\UrlPattern\MatchMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Uri\WhatWg\Url;
use Throwable;

final class UrlPatternWptTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../vendor/web-platform-tests/wpt/urlpattern/resources/urlpatterntestdata.json';

    private const COMPONENTS = [
        'protocol' => 'scheme',
        'username' => 'username',
        'password' => 'password',
        'hostname' => 'host',
        'port' => 'port',
        'pathname' => 'path',
        'search' => 'query',
        'hash' => 'fragment',
    ];

    private const EARLIER_COMPONENTS = [
        'protocol' => [],
        'hostname' => ['protocol'],
        'port' => ['protocol', 'hostname'],
        'username' => [],
        'password' => [],
        'pathname' => ['protocol', 'hostname', 'port'],
        'search' => ['protocol', 'hostname', 'port', 'pathname'],
        'hash' => ['protocol', 'hostname', 'port', 'pathname', 'search'],
    ];

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideWptTests(): iterable
    {
        $contents = file_get_contents(self::FIXTURE);

        self::assertNotFalse($contents);

        $contents = preg_replace(
            '~\\\\uD[89AB][0-9A-Fa-f]{2}(?!\\\\uD[C-Fc-f][0-9A-Fa-f]{2})'
            .'|(?<!\\\\uD[89AB][0-9A-Fa-f]{2})\\\\uD[C-Fc-f][0-9A-Fa-f]{2}~i',
            '\\uFFFD',
            $contents,
        );

        self::assertNotNull($contents);

        /** @var list<array<string, mixed>> $entries */
        $entries = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        foreach ($entries as $index => $entry) {
            yield sprintf('WPT test #%d', $index) => [$entry];
        }
    }

    #[DataProvider('provideWptTests')]
    public function test_wpt_entry(array $entry): void
    {
        if ('error' === ($entry['expected_obj'] ?? null)) {
            try {
                $this->createPattern($entry['pattern']);
            } catch (Throwable) {
                self::assertTrue(true);

                return;
            }

            self::fail('Expected the URLPattern constructor to fail.');
        }

        $pattern = $this->createPattern($entry['pattern']);

        foreach (self::COMPONENTS as $wptName => $leagueName) {
            self::assertSame(
                $this->expectedPatternComponent($entry, $wptName),
                $pattern->{$leagueName},
                sprintf('Compiled pattern component "%s".', $wptName)
            );
        }

        $inputs = $entry['inputs'] ?? [];
        $input = $this->createInput($inputs[0] ?? []);

        if ('error' === ($entry['expected_match'] ?? null)) {
            try {
                $pattern->extract($input);
            } catch (Throwable) {
                self::assertFalse($pattern->match($input));

                return;
            }

            self::fail('Expected URLPattern::extract() to fail.');
        }

        $expectedMatch = $entry['expected_match'] ?? false;

        self::assertSame(
            is_array($expectedMatch),
            $pattern->match($input),
            'URLPattern::match() result.'
        );

        $result = $pattern->extract($input);

        if (!is_array($expectedMatch)) {
            self::assertNull($result);

            return;
        }

        self::assertNotNull($result);

        $expectedInputs = $expectedMatch['inputs'] ?? $entry['inputs'];

        self::assertCount(
            count($expectedInputs),
            $result->inputs,
            'URLPattern result inputs count.'
        );

        foreach ($expectedInputs as $index => $expectedInput) {
            self::assertSame(
                $this->createInput($expectedInput),
                (string) $result->inputs[$index],
                sprintf('URLPattern result input at index %d.', $index)
            );
        }

        foreach (self::COMPONENTS as $wptName => $leagueName) {
            $expectedComponent = $expectedMatch[$wptName] ?? null;

            if (null === $expectedComponent) {
                $expectedComponent = [
                    'input' => '',
                    'groups' => in_array(
                        $wptName,
                        $entry['exactly_empty_components'] ?? [],
                        true
                    ) ? [] : ['0' => ''],
                ];
            }

            $componentResult = $result->{$leagueName};

            self::assertSame(
                $expectedComponent['input'],
                $componentResult->input,
                sprintf('Result component "%s" input.', $wptName)
            );

            self::assertSame(
                $expectedComponent['groups'],
                $componentResult->variables(),
                sprintf('Result component "%s" groups.', $wptName)
            );
        }
    }

    /**
     * @param list<mixed> $arguments
     */
    private function createPattern(array $arguments): UrlPattern
    {
        $input = $arguments[0] ?? [];

        if (is_string($input)) {
            $baseUrl = $arguments[1] ?? null;
            $options = $arguments[2] ?? [];
        } else {
            $baseUrl = $input['baseURL'] ?? null;
            $options = $arguments[1] ?? [];
        }

        if (null !== $baseUrl && !is_string($baseUrl)) {
            throw new \LogicException(sprintf(
                'Unexpected baseURL type: %s',
                get_debug_type($baseUrl),
            ));
        }

        $matchMode = ($options['ignoreCase'] ?? false)
            ? MatchMode::CaseInsensitive
            : MatchMode::CaseSensitive;

        return (new UrlPatternBuilder(
            scheme: $input['protocol'] ?? null,
            username: $input['username'] ?? null,
            password: $input['password'] ?? null,
            host: $input['hostname'] ?? null,
            port: $input['port'] ?? null,
            path: $input['pathname'] ?? null,
            query: $input['search'] ?? null,
            fragment: $input['hash'] ?? null,
            baseUrl: null === $baseUrl ? null : new Url($baseUrl),
        ))->build(
            matchMode: $matchMode,
        );
    }

    private function createInput(string|array $input): string
    {
        if (is_string($input)) {
            return $input;
        }

        $builder = (new \Uri\Rfc3986\UriBuilder())
            ->setScheme($input['protocol'] ?? null)
            ->setHost($input['hostname'] ?? null)
            ->setPort(
                isset($input['port']) && '' !== $input['port']
                    ? (int) $input['port']
                    : null
            )
            ->setPath($input['pathname'] ?? '')
            ->setQuery($input['search'] ?? null)
            ->setFragment($input['hash'] ?? null);

        if (
            isset($input['hostname'])
            && (isset($input['username']) || isset($input['password']))
        ) {
            $username = $input['username'] ?? '';
            $password = $input['password'] ?? '';

            $builder->setUserInfo(
                '' === $password ? $username : $username.':'.$password
            );
        }

        $baseUrl = null === ($input['baseURL'] ?? null)
            ? null
            : new \Uri\Rfc3986\Uri($input['baseURL']);

        return $builder->build($baseUrl)->toString();
    }

    /**
     * Reproduces the WPT runner's inferred expected component pattern.
     *
     * @param array<string, mixed> $entry
     */
    private function expectedPatternComponent(array $entry, string $component): string
    {
        $expected = $entry['expected_obj'][$component] ?? null;

        if (null !== $expected) {
            return $expected;
        }

        if (in_array(
            $component,
            $entry['exactly_empty_components'] ?? [],
            true
        )) {
            return '';
        }

        $patternInput = $entry['pattern'][0] ?? null;

        if (is_array($patternInput)) {
            $value = $patternInput[$component] ?? null;

            if (null !== $value && '' !== $value) {
                return (string) $value;
            }

            foreach (self::EARLIER_COMPONENTS[$component] as $earlierComponent) {
                if (array_key_exists($earlierComponent, $patternInput)) {
                    return '*';
                }
            }
        }

        $baseUrl = $this->patternBaseUrl($entry['pattern']);

        if (null !== $baseUrl && !in_array($component, ['username', 'password'], true)) {
            return $this->baseUrlComponent($baseUrl, $component);
        }

        return '*';
    }

    /**
     * @param list<mixed> $arguments
     */
    private function patternBaseUrl(array $arguments): ?Url
    {
        $patternInput = $arguments[0] ?? null;

        $baseUrl = is_array($patternInput)
            ? ($patternInput['baseURL'] ?? null)
            : null;

        $baseUrl ??= $arguments[1] ?? null;

        return null === $baseUrl ? null : new Url($baseUrl);
    }

    private function baseUrlComponent(Url $url, string $component): string
    {
        return match ($component) {
            'protocol' => (string) $url->getScheme(),
            'hostname' => (string) $url->getAsciiHost(),
            'port' => (string) $url->getPort(),
            'pathname' => $url->getPath(),
            'search' => (string) $url->getQuery(),
            'hash' => (string) $url->getFragment(),
            default => '*',
        };
    }
}

