module.exports = {
  globDirectory: 'dist',
  globPatterns: ['**/*.{html,js,css,png,jpg,jpeg,webp,svg,ico,ttf,woff2,json}'],
  swDest: 'dist/sw.js',
  navigateFallback: '/index.html',
  navigateFallbackDenylist: [/^\/api\//],
  clientsClaim: true,
  skipWaiting: true,
  maximumFileSizeToCacheInBytes: 6 * 1024 * 1024,
  cleanupOutdatedCaches: true,
};
