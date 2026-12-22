<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Slack\BlockKit\Blocks\SectionBlock;
use Illuminate\Notifications\Slack\SlackMessage;

class ContactFormReceived extends Notification
{
    public function __construct(public ContactMessage $contactMessage) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['slack'];
    }

    public function toSlack(object $notifiable): SlackMessage
    {
        $contact = $this->contactMessage;

        $name = $this->escape($contact->name);
        $email = $this->escape($contact->email ?: '—');
        $message = $this->escape($contact->message);
        $phone = $contact->phone
            ? $this->escape($contact->phone).' (prefers '.$contact->phone_contact_preference?->label().')'
            : '—';

        return (new SlackMessage)
            ->text("New contact form message from {$name}")
            ->headerBlock('New contact form message')
            ->sectionBlock(function (SectionBlock $block) use ($name, $email, $phone) {
                $block->field("*Name:*\n{$name}")->markdown();
                $block->field("*Email:*\n{$email}")->markdown();
                $block->field("*Phone:*\n{$phone}")->markdown();
            })
            ->sectionBlock(function (SectionBlock $block) use ($message) {
                $block->text("*Message:*\n{$message}")->markdown();
            });
    }

    /**
     * Escape Slack's control characters so visitor input cannot create mentions or disguised links.
     */
    private function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
