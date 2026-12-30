const fs = require('fs');
const path = require('path');

const indexPath = path.join(__dirname, '..', 'dist', 'index.html');
if (!fs.existsSync(indexPath)) {
  console.error('dist/index.html not found. Run expo export -p web first.');
  process.exit(1);
}

let html = fs.readFileSync(indexPath, 'utf8');

// Ensure viewport-fit=cover and lock zoom/shift for native iPhone app feel
html = html.replace(
  /<meta name="viewport"[^>]*>/i,
  '<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, shrink-to-fit=no, viewport-fit=cover" />'
);

// Update theme-color
html = html.replace(/<meta name="theme-color"[^>]*>/i, '<meta name="theme-color" content="#050914" />');

const pwaHead = `
    <!-- iOS Safari Standalone PWA Tags -->
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
    <meta name="apple-mobile-web-app-title" content="Patisserie de Zoi" />
    <link rel="manifest" href="/manifest.json" />
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png" />
    <link rel="icon" type="image/png" sizes="192x192" href="/icon-192.png" />
    <style>
      html, body {
        position: fixed;
        inset: 0;
        width: 100%;
        height: 100%;
        margin: 0;
        padding: 0;
        overflow: hidden;
        overscroll-behavior: none;
        touch-action: manipulation;
        -webkit-user-select: none;
        user-select: none;
        -webkit-touch-callout: none;
        background-color: #050914;
        font-family: -apple-system, BlinkMacSystemFont, "SF Pro Display", "SF Pro Text", "Segoe UI", Roboto, sans-serif;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
      }
      #root {
        position: fixed;
        inset: 0;
        width: 100%;
        height: 100%;
        overflow: hidden;
        overscroll-behavior: none;
        background-color: transparent;
      }
      input, textarea {
        font-family: inherit;
        -webkit-user-select: text;
        user-select: text;
        font-size: 16px;
      }
      button { font-family: inherit; }
      * { -webkit-tap-highlight-color: transparent; }
    </style>
    <script>
      if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
          navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' })
            .then(function (reg) { reg.update().catch(function () {}); })
            .catch(function () {});
        });
      }
    </script>
`;

if (!html.includes("serviceWorker.register('/sw.js'")) {
  html = html.replace('</head>', `${pwaHead}\n</head>`);
}

fs.writeFileSync(indexPath, html, 'utf8');
console.log('Injected iOS PWA meta tags, manifest, icons, and SW registration into dist/index.html');
