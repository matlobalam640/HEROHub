<?php

namespace App\Http\Controllers;

use App\Services\NewsletterCampaignService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NewsletterUnsubscribeController extends Controller
{
    public function __invoke(Request $request, NewsletterCampaignService $campaigns): View
    {
        abort_unless($request->hasValidSignature(), 403);

        $email = strtolower(trim((string) $request->query('email', '')));
        abort_unless($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL), 422);

        $campaigns->unsubscribe($email, 'one_click_link');

        return view('newsletters.unsubscribed', [
            'email' => $email,
        ]);
    }
}
