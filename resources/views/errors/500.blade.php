<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>500 Server Error — {{ config('app.name', 'Zoi Management System') }}</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #FAF7F2; color: #1F2937; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card { max-width: 440px; width: 100%; background: #fff; border: 1px solid #E7E2D8; border-radius: 16px; padding: 32px; text-align: center; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
        .eyebrow { font-size: 12px; font-weight: 600; letter-spacing: 0.1em; text-transform: uppercase; color: #A67F2E; margin: 0; }
        h1 { margin: 8px 0 0; font-size: 24px; color: #1F4D3A; }
        p { font-size: 14px; color: #4B5563; line-height: 1.5; }
        a { display: inline-block; margin-top: 20px; background: #1F4D3A; color: #fff; text-decoration: none; font-size: 14px; font-weight: 600; padding: 10px 20px; border-radius: 8px; }
    </style>
</head>
<body>
    <div class="card">
        <p class="eyebrow">Error 500</p>
        <h1>Something Went Wrong</h1>
        <p>We hit an unexpected issue while processing your request. Please wait a moment and try again, or contact the Administrator if it persists.</p>
        <a href="/">Return Home</a>
    </div>
</body>
</html>
