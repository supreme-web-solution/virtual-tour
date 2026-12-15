<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * The public Terms of Service and Privacy Policy.
 */
class LegalController extends Controller
{
    public function terms(): Response
    {
        return $this->show('terms');
    }

    public function privacy(): Response
    {
        return $this->show('privacy');
    }

    protected function show(string $document): Response
    {
        return Inertia::render('public/Legal', [
            'document' => $document,
            'supportEmail' => config('app.support_email') ?: config('mail.from.address'),
        ]);
    }
}
