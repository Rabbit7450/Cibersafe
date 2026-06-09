<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('throttle:notifications-write')->only(['markAsRead']);
    }

    public function __invoke(Request $request): View
    {
        $notifications = $request->user()->notifications()->paginate(20);

        return view('notifications.index', [
            'notifications' => $notifications,
        ]);
    }

    public function markAsRead(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->where('id', $id)->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $url = $notification->data['url'] ?? route('notifications.index');

        // Valida que la URL sea interna: debe ser un path relativo o estar en el mismo origin
        if (is_string($url)) {
            $urlParts = parse_url($url);
            $requestHost = $request->getHttpHost();

            if (isset($urlParts['host']) && $urlParts['host'] !== $requestHost) {
                // URL apunta a un host diferente - rechazo y redirijo a notificaciones
                $url = route('notifications.index');
            } elseif (! isset($urlParts['host']) && ! str_starts_with($url, '/')) {
                // URL relativa que no comienza con / - no es segura
                $url = route('notifications.index');
            }
        }

        return redirect()->to($url);
    }
}
