<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Customer details</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif; background: linear-gradient(135deg, #667eea, #764ba2); margin: 0; padding: 20px; min-height: 100vh; box-sizing: border-box; display: grid; place-items: center; color: #333; }
        main { box-sizing: border-box; width: 100%; max-width: 460px; background: white; padding: 40px; border-radius: 12px; box-shadow: 0 10px 40px rgba(0,0,0,.15); }
        h1 { margin: 0 0 12px; font-size: 24px; font-weight: 600; }
        p { color: #666; font-size: 14px; line-height: 1.6; margin: 0 0 24px; }
        label, input, button { display: block; }
        input, button { box-sizing: border-box; width: 100%; padding: 12px; margin: 6px 0 16px; border: 1px solid #bbb; border-radius: 6px; font: inherit; }
        input:focus-visible, button:focus-visible { outline: 2px solid #667eea; outline-offset: 2px; }
        button { background: #667eea; color: white; cursor: pointer; border: 0; font-weight: 600; }
        body.theme-theme-04 { position: relative; background: #f4f4f5; color: #17191d; font-family: Inter, "Segoe UI", Arial, sans-serif; isolation: isolate; }
        body.theme-theme-04::before, body.theme-theme-04::after { position: fixed; border: 1px solid #e3e4e7; border-radius: 50%; content: ""; z-index: -1; pointer-events: none; }
        body.theme-theme-04::before { top: -170px; right: -110px; width: 390px; height: 390px; }
        body.theme-theme-04::after { bottom: -130px; left: -90px; width: 280px; height: 280px; }
        body.theme-theme-04 main { padding: 40px 46px; border: 1px solid #e3e4e7; border-top: 4px solid #d71920; border-radius: 10px; box-shadow: 0 18px 55px rgb(20 24 31 / 10%); }
        body.theme-theme-04 h1 { font-family: Georgia, "Times New Roman", serif; font-size: 30px; font-weight: 500; }
        body.theme-theme-04 p { color: #656970; }
        body.theme-theme-04 button { background: #d71920; border-radius: 7px; }
        body.theme-theme-04 input:focus-visible, body.theme-theme-04 button:focus-visible { outline-color: #b40f16; }
        @media (max-width: 480px) { main, body.theme-theme-04 main { padding: 24px; } }
        .error { color: #a00; }
    </style>
</head>
<body class="theme-{{ get_active_theme() }}">
<main>
    <h1>Your details</h1>
    <p>Enter your contact details to continue to payment.</p>
    @if ($errors->any())
        <div class="error" role="alert">Please check the details you entered.</div>
    @endif
    <form method="POST" action="{{ request()->fullUrl() }}">
        @csrf
        <label for="first_name">First name</label>
        <input id="first_name" name="first_name" autocomplete="given-name" maxlength="100" required>
        <label for="last_name">Last name</label>
        <input id="last_name" name="last_name" autocomplete="family-name" maxlength="100" required>
        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required>
        <label for="contact_number">Phone with country code</label>
        <input id="contact_number" name="contact_number" type="tel" autocomplete="tel" placeholder="+94771234567" pattern="\+?[0-9]{9,15}" required>
        <button type="submit">Continue to payment</button>
    </form>
</main>
</body>
</html>
