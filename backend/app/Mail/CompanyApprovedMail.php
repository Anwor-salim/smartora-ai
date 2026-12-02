<?php

namespace App\Mail;

use App\Models\Company;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CompanyApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $planLabel;

    public function __construct(
        public Company $company,
        public ?User $adminUser,
        public string $loginUrl,
        public ?string $customSubject = null,
        public ?string $customBody = null,
    ) {
        $this->planLabel = match ($company->subscription_plan) {
            'free_trial' => 'الباقة التجريبية (شهر مجاناً)',
            'clinics_1_5' => 'باقة العيادات (1 – 5 عيادات)',
            'clinics_1_10' => 'باقة المراكز (1 – 10 عيادات)',
            'clinics_10_plus' => 'باقة المجمعات (+10 عيادات)',
            '3_months' => 'باقة 3 أشهر',
            '6_months' => 'باقة 6 أشهر',
            'yearly' => 'الباقة السنوية',
            'monthly_pro' => 'الباقة الاحترافية',
            'enterprise' => 'باقة الشركات',
            default => (string) ($company->subscription_plan ?: 'الباقة المفعّلة'),
        };
    }

    public function envelope(): Envelope
    {
        $subject = $this->customSubject ?: "تم تفعيل حساب منشأة {$this->company->name} على منصة SmartOra";

        return new Envelope(
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.company-approved',
        );
    }
}
