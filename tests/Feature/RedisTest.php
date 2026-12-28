<?php

it('opens isolated Redis sockets for each PHP request', function (string $purpose) {
    $client = app('redis')->connection($purpose)->client();

    expect($client->getConnection()->getParameters()->persistent)->toBeFalse();
})->with(['default', 'cache']);
