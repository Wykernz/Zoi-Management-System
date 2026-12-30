<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CompressApiResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (
            ! function_exists('gzencode')
            || $response->headers->has('Content-Encoding')
            || ! str_contains((string) $request->header('Accept-Encoding', ''), 'gzip')
        ) {
            return $response;
        }

        $content = $response->getContent();
        if (! is_string($content) || strlen($content) < 1024) {
            return $response;
        }

        $compressed = gzencode($content, 6);
        if ($compressed === false) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');

        $existingVary = (string) $response->headers->get('Vary', '');
        $varyParts = array_values(array_filter(array_map('trim', explode(',', $existingVary))));
        $lowerVary = array_map('strtolower', $varyParts);
        if (! in_array('accept-encoding', $lowerVary, true)) {
            $varyParts[] = 'Accept-Encoding';
        }
        $response->headers->set('Vary', implode(', ', $varyParts));
        $response->headers->set('Content-Length', (string) strlen($compressed));

        return $response;
    }
}
