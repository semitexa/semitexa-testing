<?php

declare(strict_types=1);

namespace Semitexa\Testing\Data;

use PHPUnit\Framework\Assert;
use Semitexa\Core\HttpResponse;

/** What the application answered a test request, with the assertions a test asks of it. */
final class TestResponse
{
    public function __construct(public readonly HttpResponse $response) {}

    public function status(): int
    {
        return $this->response->getStatusCode();
    }

    public function body(): string
    {
        return $this->response->getContent();
    }

    /**
     * A header's value, case-insensitive, every spelling of its name joined as
     * over HTTP ('Vary' and 'vary' are one header); null when it was not sent,
     * or sent with no value.
     */
    public function header(string $name): ?string
    {
        $values = $this->headerValues($name);

        return $values === [] ? null : implode(', ', $values);
    }

    /**
     * Every value of a header, one per line it was sent on, for the headers
     * that cannot be joined: two Set-Cookie lines joined with ', ' read as one,
     * and an Expires date already holds a comma.
     *
     * @return list<string>
     */
    public function headerValues(string $name): array
    {
        $values = [];
        foreach ($this->response->getHeaders() as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                // One by one: a keyed list unpacked with ... passes its string
                // keys as named arguments, and array_push() throws on them.
                foreach ((array) $value as $one) {
                    $values[] = (string) $one;
                }
            }
        }

        return $values;
    }

    /** The decoded JSON body, or the value at a dot path (`data.items.0.id`). */
    public function json(?string $path = null): mixed
    {
        $decoded = json_decode($this->body(), true);
        Assert::assertSame(JSON_ERROR_NONE, json_last_error(), 'The response is not JSON: ' . $this->excerpt());
        if ($path === null) {
            return $decoded;
        }
        foreach (explode('.', $path) as $key) {
            Assert::assertIsArray($decoded, "No '{$path}' in the response: " . $this->excerpt());
            Assert::assertArrayHasKey($key, $decoded, "No '{$path}' in the response: " . $this->excerpt());
            $decoded = $decoded[$key];
        }

        return $decoded;
    }

    public function assertStatus(int $expected): self
    {
        Assert::assertSame($expected, $this->status(), "Expected status {$expected}, got {$this->status()}: " . $this->excerpt());

        return $this;
    }

    public function assertOk(): self
    {
        return $this->assertStatus(200);
    }

    public function assertHeader(string $name, ?string $value = null): self
    {
        $actual = $this->header($name);
        Assert::assertNotNull($actual, "No {$name} header in the response.");
        if ($value !== null) {
            Assert::assertSame($value, $actual, "Header {$name}");
        }

        return $this;
    }

    public function assertJsonPath(string $path, mixed $expected): self
    {
        Assert::assertSame($expected, $this->json($path), "JSON at '{$path}'");

        return $this;
    }

    /**
     * The text appears in the body, as given or as a template printed it:
     * Twig escapes "O'Brien" to "O&#039;Brien", so the page shows the text
     * the raw body does not contain.
     */
    public function assertSee(string $text): self
    {
        $body = $this->body();
        $escaped = self::escaped($text);
        Assert::assertThat(
            $body,
            Assert::logicalOr(Assert::stringContains($text), Assert::stringContains($escaped)),
            $escaped === $text
            ? "The body does not contain '{$text}'. Body: " . $this->excerpt()
            : "The body contains neither '{$text}' nor its HTML-escaped form '{$escaped}'. Body: " . $this->excerpt(),
        );

        return $this;
    }

    /**
     * The text is absent, in either form, from a body that has something in
     * it: an empty body proves nothing. To prove markup was escaped
     * ('<script>' must not be there raw, '&lt;script&gt;' may), pass
     * $alsoEscaped: false.
     */
    public function assertDontSee(string $text, bool $alsoEscaped = true): self
    {
        $body = $this->body();
        Assert::assertNotSame('', $body, "The body is empty, so not seeing '{$text}' in it says nothing.");
        Assert::assertStringNotContainsString($text, $body, "The body contains '{$text}'.");
        $escaped = self::escaped($text);
        if ($alsoEscaped && $escaped !== $text) {
            Assert::assertStringNotContainsString($escaped, $body, "The body contains '{$text}' HTML-escaped, as '{$escaped}' (alsoEscaped: false looks for the raw text only).");
        }

        return $this;
    }

    /** What Twig's html escaper writes for the text. */
    private static function escaped(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function excerpt(): string
    {
        $body = $this->body();

        return strlen($body) > 500 ? substr($body, 0, 500) . '…' : $body;
    }
}
