<?php

namespace App\Http\Controllers;

use App\Ads\Attribution\AttributionTracker;
use App\Ads\Conversions\LeadContext;
use App\Ads\Tracking\TrackingSettings;
use App\Content\Inbox\StoreContactMessage;
use App\Content\Site;
use App\Http\Requests\ContactMessageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Throwable;

/** Contact form endpoint. Works as a normal form post (no JavaScript) and as a fetch request. */
class ContactController extends Controller
{
    public function store(string $locale, ContactMessageRequest $request, StoreContactMessage $store, Site $site, AttributionTracker $attribution, TrackingSettings $tracking): JsonResponse|RedirectResponse
    {
        if ($request->isSpam()) {
            return $this->respond($request, true, $site->ui('form.success'));
        }

        try {
            $touch = $attribution->stored($request);
            $context = $tracking->anyActive()
                ? LeadContext::fromRequest($request, $tracking->consentRequired(), $touch?->clickIdType === 'ttclid' ? $touch->clickId : null)
                : null;
            $result = $store->handle($request->validated(), $locale, $request->ip(), $request->userAgent(), $touch, $context);
        } catch (Throwable $e) {
            report($e);

            return $this->respond($request, false, $site->ui('form.failure'), 500);
        }

        return $this->respond($request, true, $site->ui($result['created'] ? 'form.success' : 'form.already_sent'), created: $result['created']);
    }

    private function respond(ContactMessageRequest $request, bool $ok, string $message, int $status = 200, bool $created = false): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $message, 'created' => $created], $status);
        }

        return redirect()->to(url()->previous().'#contact')->with('contact_status', ['ok' => $ok, 'message' => $message]);
    }
}
