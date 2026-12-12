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

        $phone = $contact->phone
            ? $contact->phone.' (prefers '.$contact->phone_contact_preference?->label().')'
            : '—';

        return (new SlackMessage)
            ->text("New contact form message from {$contact->name}")
            ->headerBlock('New contact form message')
            ->sectionBlock(function (SectionBlock $block) use ($contact, $phone) {
                $block->field("*Name:*\n{$contact->name}")->markdown();
                $block->field("*Email:*\n".($contact->email ?: '—'))->markdown();
                $block->field("*Phone:*\n{$phone}")->markdown();
            })
            ->sectionBlock(function (SectionBlock $block) use ($contact) {
                $block->text("*Message:*\n{$contact->message}")->markdown();
            });
    }
}
