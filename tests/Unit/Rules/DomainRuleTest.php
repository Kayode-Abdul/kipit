<?php

use App\Rules\Domain;
use Illuminate\Support\Facades\Validator;

beforeEach(function () {
    config(['tenancy.central_domains' => ['kipitpos.com']]);
});

it('accepts lowercase shop subdomains', function () {
    $validator = Validator::make(
        ['domain' => 'my-shop'],
        ['domain' => [new Domain]]
    );

    expect($validator->passes())->toBeTrue();
});

it('accepts uppercase input by normalizing to lowercase', function () {
    $validator = Validator::make(
        ['domain' => 'MyShop'],
        ['domain' => [new Domain]]
    );

    expect($validator->passes())->toBeTrue();
});

it('rejects spaces and invalid characters', function () {
    $validator = Validator::make(
        ['domain' => 'my shop'],
        ['domain' => [new Domain]]
    );

    expect($validator->fails())->toBeTrue();
});
