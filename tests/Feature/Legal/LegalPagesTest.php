<?php

use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inertia.ssr.enabled' => false, 'app.support_email' => 'help@tourverse.test']);
});

test('the terms and privacy policy are public', function (string $route, string $document) {
    $this->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/Legal')
            ->where('document', $document)
            ->where('supportEmail', 'help@tourverse.test'));
})->with([
    ['legal.terms', 'terms'],
    ['legal.privacy', 'privacy'],
]);

test('the legal pages fall back to the sending address when no support address is set', function () {
    config(['app.support_email' => null, 'mail.from.address' => 'hello@tourverse.test']);

    $this->get(route('legal.terms'))->assertInertia(fn (Assert $page) => $page->where('supportEmail', 'hello@tourverse.test'));
});
