<?php

namespace App\Content\Sections\Types;

use App\Content\Fields\Field;
use App\Content\Sections\SectionContext;
use App\Content\Sections\SectionData;
use App\Content\Sections\SectionType;
use Illuminate\Support\Str;

/**
 * Lead form for campaigns and landing pages: title, short pitch and a form (name, e-mail, optional phone,
 * interest and details). Sent leads land in the inbox with their campaign source and fire the lead pixels.
 */
class LeadFormSection extends SectionType
{
    public function key(): string
    {
        return 'lead_form';
    }

    public function label(): string
    {
        return __('Lead form');
    }

    public function description(): string
    {
        return __('A focused form for campaigns: name, e-mail, phone and interest. Counts as a conversion.');
    }

    public function icon(): string
    {
        return 'heroicon-o-identification';
    }

    public function defaultAnchor(): ?string
    {
        return 'form';
    }

    public function presets(): array
    {
        return ['dark' => __('Dark'), 'paper' => __('Paper (light)'), 'brick' => __('Brick')];
    }

    public function fields(): array
    {
        return [
            $this->eyebrow(),
            Field::title('title', 'Title')->translatable()->required(),
            Field::textarea('text', 'Text')->translatable()->max(600),
            Field::items('points', 'Short points beside the form', [
                Field::text('text', 'Point')->translatable()->max(120),
            ], 6),
            Field::text('name_label', 'Form: name')->translatable()->max(60),
            Field::text('email_label', 'Form: e-mail')->translatable()->max(60),
            Field::toggle('show_phone', 'Ask for a phone number'),
            Field::toggle('phone_required', 'Phone number is required', false),
            Field::text('phone_label', 'Form: phone')->translatable()->max(60),
            Field::items('interests', 'Choices in the form (optional)', [
                Field::text('label', 'Choice')->translatable()->max(60),
            ], 10),
            Field::text('interest_label', 'Form: choice label')->translatable()->max(60),
            Field::toggle('show_message', 'Ask for details', false),
            Field::text('message_label', 'Form: details')->translatable()->max(60),
            Field::text('submit_label', 'Form: send button')->translatable()->max(40)->required(),
            Field::text('note', 'Note under the button')->translatable()->max(200),
            Field::text('success_message', 'Message after sending')->translatable()->max(200),
            Field::text('error_message', 'Message when sending fails')->translatable()->max(200),
        ];
    }

    public function defaults(): array
    {
        return [
            'title' => ['ar' => 'احجز *استشارتك* المجانية', 'en' => 'Book your *free* consultation'],
            'name_label' => ['ar' => 'الاسم', 'en' => 'Name'],
            'email_label' => ['ar' => 'البريد الإلكتروني', 'en' => 'E-mail'],
            'phone_label' => ['ar' => 'رقم الجوال / واتساب', 'en' => 'Phone / WhatsApp'],
            'interest_label' => ['ar' => 'مهتم بـ', 'en' => 'Interested in'],
            'message_label' => ['ar' => 'تفاصيل', 'en' => 'Details'],
            'submit_label' => ['ar' => 'أرسل', 'en' => 'Send'],
            'success_message' => ['ar' => 'وصلت رسالتك، هنتواصل معاك قريب.', 'en' => 'Thanks! We will get back to you shortly.'],
            'error_message' => ['ar' => 'تعذّر الإرسال، حاول مرة أخرى.', 'en' => 'Could not send. Please try again.'],
        ] + parent::defaults();
    }

    public function prepare(SectionData $section, SectionContext $context): array
    {
        return [
            'submissionKey' => (string) Str::uuid(),
            'landingId' => ($context->page['landing'] ?? false) ? (int) ($context->page['id'] ?? 0) : null,
        ];
    }
}
