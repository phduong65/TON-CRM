<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Giữ nguyên query string (page, search, filter, sort...) của trang danh sách
 * sau khi submit form (store/update/destroy/approve...) rồi redirect về chính trang đó.
 *
 * Điều kiện: request không phải GET/HEAD, response là redirect không có query,
 * và đích redirect trùng path với trang Referer (cùng host) đang có query.
 */
class PreserveListQuery
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe() || ! $response instanceof RedirectResponse) {
            return $response;
        }

        $referer = $request->headers->get('referer');
        if (! $referer) {
            return $response;
        }

        $ref = parse_url($referer);
        $target = parse_url($response->getTargetUrl());

        if (empty($ref['query']) || ! empty($target['query']) || ! empty($target['fragment'])) {
            return $response;
        }

        if (($ref['host'] ?? null) !== ($target['host'] ?? null)
            || rtrim($ref['path'] ?? '/', '/') !== rtrim($target['path'] ?? '/', '/')) {
            return $response;
        }

        $response->setTargetUrl($response->getTargetUrl().'?'.$ref['query']);

        return $response;
    }
}
