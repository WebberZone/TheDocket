<?php

namespace App\Http\Controllers;

use App\Services\Email\EmailInbox;
use App\Services\Email\EmailReceiver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where a mail route (a Cloudflare Email Worker, or a provider's webhook)
 * hands messages over. The intake token is its only credential.
 *
 * @since 0.22.0
 */
class EmailInboundController extends Controller
{
    /**
     * Takes a raw message with the recipient in X-Envelope-To, or JSON with
     * "to" and "raw". A 5xx asks the sender to try again later.
     *
     * @since 0.22.0
     */
    public function __invoke(Request $request, EmailInbox $inbox, EmailReceiver $receiver): JsonResponse
    {
        // A header, or a basic-auth password for webhooks that cannot set one.
        $token = (string) ($request->bearerToken() ?? $request->getPassword());

        abort_unless($inbox->enabled() && $inbox->accepts($token), 404);

        $limit = (int) config('docket.email.max_kb') * 1024;
        // JSON escaping can make the body larger than the message inside it.
        abort_if((int) $request->header('Content-Length') > $limit * 2, 413);

        if ($request->isJson()) {
            $raw = $request->input('raw');
            $to = $request->input('to');
        } else {
            $raw = $request->getContent();
            $to = $request->header('X-Envelope-To');
        }

        abort_unless(is_string($raw) && $raw !== '' && is_string($to), 422);
        abort_if(strlen($raw) > $limit, 413);

        $outcome = $receiver->receive($raw, $to);

        return response()->json(['status' => $outcome], match ($outcome) {
            EmailReceiver::CAPTURED => 201,
            EmailReceiver::IGNORED => 202,
            EmailReceiver::FULL => 503,
            default => 200,
        });
    }
}
