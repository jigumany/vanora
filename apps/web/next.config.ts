import type { NextConfig } from 'next';

const nextConfig: NextConfig = {
  distDir: process.env.NEXT_DIST_DIR ?? '.next',
  async rewrites() {
    const apiBase = (process.env.API_INTERNAL_URL ?? 'http://localhost:8000/api/v1').replace(/\/$/, '');
    const apiRoot = apiBase.replace(/\/api\/v1$/, '');
    return [
      { source: '/api/v1/:path*', destination: `${apiBase}/:path*` },
      { source: '/sanctum/:path*', destination: `${apiRoot}/sanctum/:path*` },
    ];
  },
  images: {
    remotePatterns: [{ protocol: 'https', hostname: 'images.pexels.com', pathname: '/photos/**' }],
  },
  async headers() {
    return [{
      source: '/:path*',
      headers: [
        { key: 'X-Content-Type-Options', value: 'nosniff' },
        { key: 'X-Frame-Options', value: 'DENY' },
        { key: 'Referrer-Policy', value: 'strict-origin-when-cross-origin' },
        { key: 'Permissions-Policy', value: 'camera=(), microphone=(), geolocation=()' },
        { key: 'Cross-Origin-Opener-Policy', value: 'same-origin' },
      ],
    }];
  },
};

export default nextConfig;
