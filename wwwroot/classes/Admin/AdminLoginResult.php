<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum AdminLoginResult
{
    case LoggedIn;
    case WrongCredentials;
    case TooManyAttempts;
}
