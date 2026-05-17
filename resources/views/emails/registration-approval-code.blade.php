<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <title>Код підтвердження реєстрації</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.5;">
    <h2>Нова заявка на реєстрацію PrintService</h2>

    <p><strong>Код підтвердження:</strong> {{ $approvalCode }}</p>
    <p><strong>Дійсний до:</strong> {{ \Illuminate\Support\Carbon::parse($registrationData['approval_code_expires_at'])->format('d.m.Y H:i') }}</p>

    <hr>

    <p><strong>Компанія:</strong> {{ $registrationData['company_name'] }}</p>
    <p><strong>Код клієнта:</strong> {{ $registrationData['tenant_code'] ?: 'буде згенеровано автоматично' }}</p>
    <p><strong>Ім'я:</strong> {{ $registrationData['name'] }}</p>
    <p><strong>Email:</strong> {{ $registrationData['email'] }}</p>
    <p><strong>IP:</strong> {{ $registrationData['ip_address'] }}</p>
</body>
</html>
