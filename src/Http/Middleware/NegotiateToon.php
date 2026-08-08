<?php

declare(strict_types=1);

namespace DigitalCoreHub\Toon\Http\Middleware;

use Closure;
use DigitalCoreHub\Toon\ToonManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content negotiation: return TOON when the client asks for it.
 *
 * Register on any route group whose JSON responses you want available as TOON
 * too — useful for endpoints feeding an LLM, where the format cuts token count
 * substantially on uniform collections.
 *
 *     Route::middleware(NegotiateToon::class)->group(...)
 */
class NegotiateToon
{
    public function __construct(
        private readonly ToonManager $toon,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! $this->wantsToon($request) || ! $response instanceof JsonResponse) {
            return $response;
        }

        // JsonResponse'un ham içeriğini tekrar çözüp encode ediyoruz; assoc=false
        // olmalı, yoksa boş objeler boş diziye dönüşüp gövde bozuluyor.
        $data = json_decode($response->getContent() ?: 'null', false);

        return response(
            $this->toon->encode($data),
            $response->getStatusCode(),
            array_merge($response->headers->all(), ['Content-Type' => $this->toon->contentType()]),
        );
    }

    private function wantsToon(Request $request): bool
    {
        $accept = (string) $request->header('Accept', '');

        return str_contains($accept, 'text/toon') || str_contains($accept, 'application/toon');
    }
}
