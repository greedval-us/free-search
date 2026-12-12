<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\Notifications\UserNotificationService;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private readonly UserNotificationService $notifications) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => [
                ...$this->nameRules(),
                'regex:/^[A-Za-z0-9\\s.\'-]+$/',
            ],
            'email' => [
                ...$this->emailRules(),
                'email:rfc,dns',
            ],
            'password' => $this->passwordRules(),
            'accept_service_rules' => [
                'accepted',
            ],
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        $this->notifications->sendWelcome($user);

        return $user;
    }
}
