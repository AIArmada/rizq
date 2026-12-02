<?php

use App\Support\ActionFailure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class);

test('action failure feedback never exposes database statements', function (): void {
    $failure = new QueryException('sqlite', 'select * from secret_table where token = ?', ['secret-token'], new PDOException('Internal database failure'));

    expect(ActionFailure::message($failure))->toBe('The action could not be completed. Please try again.');
});

test('action failure feedback preserves validation and client errors', function (): void {
    expect(ActionFailure::message(ValidationException::withMessages(['domain' => 'The domain is invalid.'])))->toBe('The domain is invalid.')
        ->and(ActionFailure::message(new HttpException(422, 'Choose an approved offer.')))->toBe('Choose an approved offer.')
        ->and(ActionFailure::message(new AuthorizationException('Only verified sites can submit offers.')))->toBe('Only verified sites can submit offers.');
});
