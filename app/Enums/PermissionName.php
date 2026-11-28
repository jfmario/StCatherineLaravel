<?php

namespace App\Enums;

enum PermissionName: string
{
    case ManageMusicLibrary = 'manage-music-library';
    case ManageTextLibrary = 'manage-text-library';
    case InviteUser = 'invite-user';
}
