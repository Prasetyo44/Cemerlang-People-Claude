<?php

namespace Tests\Unit;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Models\User;
use Tests\TestCase;

class InitialsAvatarProviderTest extends TestCase
{
    public function test_avatar_is_built_locally_from_initials(): void
    {
        $avatar = (new InitialsAvatarProvider)->get(new User(['name' => 'Sri Wahyuni Lestari']));

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $avatar);
        $this->assertStringContainsString('>SW</text>', base64_decode(substr($avatar, strlen('data:image/svg+xml;base64,'))));
    }
}
