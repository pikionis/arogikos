<?php

declare(strict_types=1);

use Database\Seeders\CategorySeeder;
use Database\Seeders\SettingsSeeder;

/*
| /llms.txt is what AI assistants read when they look the centre up. It must
| exist, be plain text, and carry the contact details and every service.
*/

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    $this->seed(CategorySeeder::class);
});

it('serves llms.txt as plain text with contact details and services', function () {
    $response = $this->get('/llms.txt');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/plain');

    $body = $response->getContent();

    expect($body)
        ->toStartWith('# ')
        ->toContain(setting('phone'))
        ->toContain(setting('address'))
        ->toContain('## Υπηρεσίες');

    foreach (content_items('services.services') as $service) {
        expect($body)->toContain('### '.$service['name']);
    }
});
