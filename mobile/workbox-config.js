module.exports = {
  globDirectory: 'dist',
  globPatterns: [
    '**/*.{html,js,css,png,jpg,jpeg,webp,svg,ico,woff2,json}',
    'assets/node_modules/@expo/vector-icons/build/vendor/react-native-vector-icons/Fonts/Ionicons.*.ttf',
  ],
  globIgnores: ['sw.js', 'sw.js.map', 'workbox-*.js', 'workbox-*.js.map'],
  swDest: 'dist/sw.js',
  inlineWorkboxRuntime: true,
  sourcemap: false,
  navigateFallback: '/index.html',
  navigateFallbackDenylist: [/^\/api\//],
  ignoreURLParametersMatching: [/.*/],
  clientsClaim: true,
  skipWaiting: true,
  maximumFileSizeToCacheInBytes: 8 * 1024 * 1024,
  cleanupOutdatedCaches: true,
  runtimeCaching: [
    {
      urlPattern: /\/(_expo|assets)\//,
      handler: 'CacheFirst',
      options: {
        cacheName: 'zoi-static-assets',
        expiration: {
          maxEntries: 80,
          maxAgeSeconds: 60 * 60 * 24 * 60,
        },
      },
    },
    {
      urlPattern: /^https:\/\/.*\.supabase\.co\/storage\/v1\/object\/public\/.*/,
      handler: 'CacheFirst',
      options: {
        cacheName: 'zoi-uploaded-images',
        cacheableResponse: {
          statuses: [0, 200],
        },
        expiration: {
          maxEntries: 150,
          maxAgeSeconds: 60 * 60 * 24 * 60,
        },
      },
    },
  ],
};
