<?php

namespace App\Enums;

enum PermissionName: string
{
    case ManageMusicLibrary = 'manage-music-library';
    case ManageTextLibrary = 'manage-text-library';
    case ManageChoirBook = 'manage-choir-book';
    case ManageCongregationBooklet = 'manage-congregation-booklet';
    case InviteUser = 'invite-user';
    case ManagePosts = 'manage-posts';
    case ManagePages = 'manage-pages';
    case ManageCalendar = 'manage-calendar';
    case ManageFoodPantry = 'manage-food-pantry';
    case UseAssistant = 'use-assistant';
}
