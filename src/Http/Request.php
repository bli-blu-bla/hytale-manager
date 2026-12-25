<?php

namespace App\Http;

/**
 * Read access to the current request. Wraps the superglobals once at
 * construction, so tests can build a Request from plain arrays.
 */
class Request
{
    private ?array $json = null;

    public function __construct(
        private array $query = [],
        private array $post = [],
        private array $server = [],
        private ?string $body = null,
    ) {
        if (!$query && !$post && !$server) {
            $this->query = $_GET;
            $this->post = $_POST;
            $this->server = $_SERVER;
        }
    }

    /**
     * HTTP method, honouring a `_method` field on POST forms so a form can
     * send DELETE or PATCH.
     */
    public function method(): string
    {
        $method = strtoupper($this->server['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'POST' && is_string($this->post['_method'] ?? null)) {
            $override = strtoupper($this->post['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                return $override;
            }
        }
        return $method;
    }

    public function isGet(): bool
    {
        return in_array($this->method(), ['GET', 'HEAD'], true);
    }

    public function path(): string
    {
        return parse_url((string) ($this->server['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    }

    /** Path plus query string - where to send someone back after login. */
    public function fullPath(): string
    {
        return (string) ($this->server['REQUEST_URI'] ?? '/');
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * A POST field, or - for JSON requests - a field of the decoded body.
     * Only strings and arrays come back; anything else reads as null.
     */
    public function post(string $key, mixed $default = null): mixed
    {
        $source = $this->isJson() ? $this->json() : $this->post;
        return $source[$key] ?? $default;
    }

    /** POST field as a trimmed string ('' when missing or not a string). */
    public function string(string $key): string
    {
        $value = $this->post($key);
        return is_string($value) ? trim($value) : '';
    }

    public function boolean(string $key): bool
    {
        return filter_var($this->post($key), FILTER_VALIDATE_BOOLEAN);
    }

    /** All input fields, query and body merged (body wins). */
    public function all(): array
    {
        return array_merge($this->query, $this->isJson() ? $this->json() : $this->post);
    }

    public function only(string ...$keys): array
    {
        return array_intersect_key($this->all(), array_flip($keys));
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $this->server[$key] ?? null;
    }

    public function isJson(): bool
    {
        return str_contains((string) ($this->server['CONTENT_TYPE'] ?? ''), 'json');
    }

    public function wantsJson(): bool
    {
        return $this->isJson() || str_contains((string) $this->header('Accept'), 'application/json');
    }

    public function json(): array
    {
        return $this->json ??= $this->validJson() ?? [];
    }

    /** The decoded body, or null when it is no JSON object or list - json() hides that. */
    public function validJson(): ?array
    {
        $decoded = json_decode($this->body ?? (string) file_get_contents('php://input'), true);
        return is_array($decoded) ? $decoded : null;
    }

    public function contentType(): string
    {
        return strtolower(trim(explode(';', (string) ($this->server['CONTENT_TYPE'] ?? ''))[0]));
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return mb_substr((string) ($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function isSecure(): bool
    {
        return ($this->server['HTTPS'] ?? '') === 'on'
            || ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }
}
