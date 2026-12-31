<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><title>{{ $title }}</title></head>
<body style="margin:0;padding:24px;background:#f6f7f9;font-family:Inter,Segoe UI,Arial,sans-serif;color:#111827;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;">
        <tr><td style="padding:24px 28px;">
            <p style="margin:0 0 4px;font-size:13px;color:#6b7280;">Bonjour {{ $username }},</p>
            <h1 style="margin:0 0 12px;font-size:20px;color:#312e81;">{{ $title }}</h1>
            <p style="margin:0 0 20px;font-size:15px;line-height:1.5;">{{ $body }}</p>
            @if ($link)
                <p style="margin:0 0 8px;"><a href="{{ $link }}" style="display:inline-block;padding:10px 18px;background:#4f46e5;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Ouvrir Scores</a></p>
            @endif
        </td></tr>
        <tr><td style="padding:14px 28px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;">
            Vous recevez cet email selon vos préférences de notification.
            <a href="{{ $settings }}" style="color:#4f46e5;">Choisir les notifications reçues par email</a>
        </td></tr>
    </table>
</body>
</html>
