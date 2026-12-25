<?php

namespace App\Http;

/**
 * The response under construction. Controllers either return a string (HTML),
 * an array (JSON) or this object after calling one of the builders, e.g.
 * `return response()->redirect('/login')`.
 */
class Response
{
    private int $status = 200;
    private array $headers = [];
    private string $body = '';
    private bool $sent = false;

    public function status(int $status): static
    {
        $this->status = $status;
        return $this;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function header(string $name, string $value): static
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function getHeader(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public function body(string $body): static
    {
        $this->body = $body;
        return $this;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function redirect(string $url, int $status = 303): static
    {
        return $this->status($status)->header('Location', $url)->body('');
    }

    /** Back to the referring page of this app, or $fallback. */
    public function back(string $fallback = '/'): static
    {
        $referer = (string) request()->header('Referer');
        $target = parse_url($referer, PHP_URL_PATH);
        $query = parse_url($referer, PHP_URL_QUERY);

        return $this->redirect(self::safePath($target ? $target . ($query ? "?$query" : '') : '', $fallback));
    }

    public function json(mixed $data, int $status = 200): static
    {
        return $this->status($status)
            ->header('Content-Type', 'application/json')
            ->body(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function html(string $html, int $status = 200): static
    {
        return $this->status($status)->header('Content-Type', 'text/html; charset=utf-8')->body($html);
    }

    public function view(string $view, array $data = [], int $status = 200): static
    {
        return $this->html(view()->render($view, $data), $status);
    }

    /** Turns whatever a controller method returned into this response. */
    public function from(mixed $result): static
    {
        return match (true) {
            $result instanceof self => $result,
            is_string($result) => $this->html($result, $this->status),
            is_array($result) || is_object($result) => $this->json($result, $this->status),
            default => $this,
        };
    }

    public function send(): void
    {
        if ($this->sent) {
            return;
        }
        $this->sent = true;

        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header("$name: $value");
            }
        }
        echo $this->body;
    }

    /**
     * Accepts only a local path ("/users?x=1"), so a `?redirect=` parameter
     * can never send someone to another site ("//evil.example", "https://…").
     */
    public static function safePath(?string $path, string $fallback = '/'): string
    {
        if (!$path || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
            return $fallback;
        }
        return $path;
    }
}
