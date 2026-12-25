<?php

namespace App\Http\Controllers\Customer;

use App\Models\PrintSession;
use App\Support\LiveConnection;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Broadcast;

/** Lets a customer listen to their own session's channel and no other. EnterPrintSession has checked the cookie. */
class LiveController
{
    public function __invoke(Request $request, PrintSession $printSession): Response
    {
        $channel = 'private-'.LiveConnection::sessionChannel($printSession);
        $data = $request->validate([
            'socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string'],
        ]);
        $broadcaster = Broadcast::connection();

        abort_unless($data['channel_name'] === $channel && $broadcaster instanceof PusherBroadcaster, 403);

        return response($broadcaster->getPusher()->authorizeChannel($channel, $data['socket_id']))
            ->header('Content-Type', 'application/json');
    }
}
