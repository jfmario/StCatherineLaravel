<?php

namespace App\Enums;

enum PermissionName: string
{
    case ManageMusicLibrary = 'manage-music-library';
    case InviteUser = 'invite-user';
}
