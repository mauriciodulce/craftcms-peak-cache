<?php

use Illuminate\Support\Facades\File;

it('saves a page and serves the file', function () {
    $visits = 0;
    page('about', function () use (&$visits) {
        $visits++;

        return "<p>Visit {$visits}</p>";
    });

    $this->get('https://localhost/about')->assertOk()->assertHeader('X-Peak-Cache', 'saved')->assertSee('Visit 1');
    expect(File::get(pageFile('/about')))->toBe('<p>Visit 1</p>');

    $this->get('https://localhost/about')->assertOk()->assertHeader('X-Peak-Cache', 'hit')->assertSee('Visit 1')
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8');
    expect($visits)->toBe(1);
});
