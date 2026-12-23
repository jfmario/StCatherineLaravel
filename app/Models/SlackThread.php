<?php

namespace App\Models;

use Database\Factories\SlackThreadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A Slack thread the assistant has been mentioned in. The thread, not any one user,
 * owns its conversation so that everyone in it can continue it.
 */
#[Fillable(['channel_id', 'thread_ts', 'conversation_id'])]
class SlackThread extends Model
{
    /** @use HasFactory<SlackThreadFactory> */
    use HasFactory;
}
