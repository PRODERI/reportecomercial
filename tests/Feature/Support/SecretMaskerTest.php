<?php

use App\Support\SecretMasker;

it('masks the bitrix24 webhook url wherever it appears in a message', function () {
    config(['services.bitrix24.webhook_url' => 'https://acoficum.bitrix24.co/rest/39/supersecrettoken/']);

    $message = 'Connection refused for https://acoficum.bitrix24.co/rest/39/supersecrettoken/user.get';
    $masked = SecretMasker::mask($message);

    expect($masked)->not->toContain('supersecrettoken');
    expect($masked)->toStartWith('Connection refused for http');
});

it('masks the facebook system user token wherever it appears in a message', function () {
    config(['services.facebook_ads.system_user_token' => 'EAAsecretlonglivedtoken123']);

    $message = 'OAuthException: token EAAsecretlonglivedtoken123 is invalid';
    $masked = SecretMasker::mask($message);

    expect($masked)->not->toContain('EAAsecretlonglivedtoken123');
});

it('leaves the message untouched when no secrets are configured', function () {
    config([
        'services.bitrix24.webhook_url' => null,
        'services.facebook_ads.system_user_token' => null,
    ]);

    $message = 'Some unrelated error message';

    expect(SecretMasker::mask($message))->toBe($message);
});
