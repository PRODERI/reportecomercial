<?php

use App\Livewire\Dashboard\Ga4\TopPaginas;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('renders the top pages table', function () {
    DataSnapshot::create([
        'source' => 'ga4',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => ['por_pagina' => [['date' => '20260815', 'pagePath' => '/inicio', 'screenPageViews' => 500]]],
    ]);

    Livewire::test(TopPaginas::class)->assertOk()->assertSee('/inicio');
});
