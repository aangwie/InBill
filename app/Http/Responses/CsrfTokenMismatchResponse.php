<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Penanganan terpusat untuk error 419 (Page Expired / CSRF token mismatch).
 *
 * Tiga jalur:
 *  - Permintaan JSON / AJAX  : 419 + kode `csrf_token_mismatch` + flag `refresh`
 *                              agar frontend dapat memperbarui token lalu mengulang.
 *  - Halaman web dengan asal  : redirect kembali ke halaman asal + pesan ramah
 *    (referer) yang aman        dan input lama dipertahankan (tanpa password).
 *  - Tanpa referer            : arahkan ke halaman yang relevan (login/dashboard).
 *
 * Alasan redirect (bukan halaman error mati): pengguna yang sedang mengisi form
 * panjang cukup melihat notifikasi dan mencoba lagi, tanpa kehilangan konteks.
 */
class CsrfTokenMismatchResponse
{
    public const MESSAGE = 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan muat ulang halaman lalu coba lagi.';

    public const CODE = 'csrf_token_mismatch';

    /**
     * Kunci flash message yang ditampilkan banner global pada layout.
     */
    public const FLASH_KEY = 'csrf_expired';

    /**
     * Status HTTP untuk "Page Expired".
     */
    public const STATUS = 419;

    /**
     * Kunci input yang tidak boleh dikembalikan ke form.
     *
     * @var list<string>
     */
    protected const EXCLUDED_INPUT = [
        '_token',
        '_method',
        'password',
        'password_confirmation',
        'current_password',
        'proof',
    ];

    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        if ($this->wantsJson($request)) {
            return $this->jsonResponse();
        }

        $previous = $this->safePreviousUrl($request);

        if ($previous === null) {
            return $this->fallbackRedirect($request);
        }

        return redirect()
            ->to($previous)
            ->withInput($request->except(self::EXCLUDED_INPUT))
            ->with(self::FLASH_KEY, self::MESSAGE);
    }

    /**
     * Permintaan yang mengharapkan JSON (API, AJAX, fetch).
     */
    protected function wantsJson(Request $request): bool
    {
        return $request->is('api/*')
            || $request->expectsJson()
            || $request->ajax()
            || $request->wantsJson();
    }

    protected function jsonResponse(): JsonResponse
    {
        return response()->json([
            'message' => self::MESSAGE,
            'code' => self::CODE,
            'refresh' => true,
        ], self::STATUS);
    }

    /**
     * URL asal yang aman untuk redirect balik.
     *
     * Menerima referer absolut maupun relatif (relatif selalu same-origin),
     * tetapi menolak skema selain http/https, host berbeda (open redirect),
     * dan endpoint logout.
     */
    protected function safePreviousUrl(Request $request): ?string
    {
        $candidate = $this->referer($request) ?? $this->sessionPreviousUrl();

        if ($candidate === null || trim($candidate) === '') {
            return null;
        }

        $target = parse_url($candidate);

        if ($target === false) {
            return null;
        }

        // Tolak skema berbahaya seperti javascript: atau data:.
        $scheme = strtolower((string) ($target['scheme'] ?? ''));

        if ($scheme !== '' && ! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $path = (string) ($target['path'] ?? '');

        if ($path !== '' && $this->isLogoutPath($path)) {
            return null;
        }

        // Tanpa host berarti URL relatif → pasti menuju aplikasi ini.
        if (! isset($target['host'])) {
            return $candidate;
        }

        $current = parse_url($request->getSchemeAndHttpHost());

        $targetHost = $target['host'].(isset($target['port']) ? ':'.$target['port'] : '');
        $currentHost = ($current['host'] ?? '').(isset($current['port']) ? ':'.$current['port'] : '');

        if (strcasecmp($targetHost, $currentHost) !== 0) {
            return null;
        }

        return $candidate;
    }

    protected function referer(Request $request): ?string
    {
        $referer = $request->headers->get('referer');

        return is_string($referer) && $referer !== '' ? $referer : null;
    }

    protected function sessionPreviousUrl(): ?string
    {
        try {
            if (! app('session')->isStarted()) {
                return null;
            }

            return app('session')->previousUrl();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function isLogoutPath(string $path): bool
    {
        return str_ends_with(rtrim($path, '/'), '/logout') || rtrim($path, '/') === 'logout';
    }

    /**
     * Tanpa referer yang aman: arahkan ke halaman yang masuk akal.
     */
    protected function fallbackRedirect(Request $request): RedirectResponse
    {
        $target = $request->user() !== null ? route('admin.dashboard') : route('login');

        return redirect()->to($target)->with(self::FLASH_KEY, self::MESSAGE);
    }
}
