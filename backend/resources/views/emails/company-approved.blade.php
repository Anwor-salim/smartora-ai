<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $customSubject ?: "تفعيل حساب {$company->name}" }}</title>
</head>
<body style="margin:0;padding:24px;background-color:#F6F7F9;font-family:'Segoe UI',Tahoma,Arial,sans-serif;color:#181A1F;direction:rtl;text-align:right;">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #E5E7EB;">
        <tr>
            <td style="background:#1F2227;padding:22px 28px;border-bottom:4px solid #10B981;">
                <span style="display:inline-block;background:#10B981;color:#ffffff;font-weight:900;font-size:15px;padding:6px 12px;border-radius:10px;">SmartOra AI</span>
                <div style="color:#E2E8F0;font-size:13px;margin-top:8px;">منصة الأتمتة الذكية لخدمة العملاء والمبيعات</div>
            </td>
        </tr>
        <tr>
            <td style="padding:28px;">
                <h1 style="margin:0 0 12px;font-size:20px;font-weight:800;color:#181A1F;">
                    مرحباً {{ $adminUser?->name ?: $company->name }}،
                </h1>

                @if(!empty($customBody))
                    <div style="font-size:15px;line-height:1.85;color:#334155;white-space:pre-line;margin-bottom:20px;">{{ $customBody }}</div>
                @else
                    <p style="margin:0 0 14px;font-size:15px;line-height:1.8;color:#334155;">
                        يسعدنا إبلاغك بأنه تم اعتماد وتفعيل حساب منشأة <strong>{{ $company->name }}</strong> على منصة SmartOra بنجاح.
                    </p>
                    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:16px 0;">
                        <tr>
                            <td style="padding:14px 18px;font-size:14px;line-height:1.8;color:#334155;">
                                <div><strong>الباقة المفعّلة:</strong> {{ $planLabel }}</div>
                                @if($company->subscription_expires_at)
                                    <div><strong>تاريخ الانتهاء:</strong> {{ $company->subscription_expires_at->format('Y-m-d') }}</div>
                                @endif
                                <div><strong>بريد الدخول:</strong> <span dir="ltr">{{ $adminUser?->email ?: $company->email }}</span></div>
                            </td>
                        </tr>
                    </table>
                    <p style="margin:0 0 20px;font-size:14px;line-height:1.8;color:#475569;">
                        يمكنك الآن الدخول إلى لوحة التحكم لرفع ملفات الأسعار أو إعداد الكتالوج وربط قنوات التواصل الخاصة بمنشأتك.
                    </p>
                @endif

                <div style="text-align:center;margin:24px 0 8px;">
                    <a href="{{ $loginUrl }}" style="display:inline-block;background:#10B981;color:#ffffff;text-decoration:none;font-weight:800;font-size:14px;padding:12px 28px;border-radius:12px;">
                        الدخول إلى لوحة المنشأة
                    </a>
                </div>
            </td>
        </tr>
        <tr>
            <td style="background:#F8FAFC;padding:16px 28px;border-top:1px solid #E5E7EB;font-size:12px;color:#64748B;">
                هذه الرسالة صادرة من إدارة منصة SmartOra AI. في حال احتجت لأي مساعدة في الربط أو الإعداد، يمكنك الرد مباشرة على هذا البريد.
            </td>
        </tr>
    </table>
</body>
</html>
