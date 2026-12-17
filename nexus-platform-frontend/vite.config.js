import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';

const LOCAL_HOSTNAMES = new Set(['localhost', '127.0.0.1', '0.0.0.0', '::1', '[::1]']);

export default defineConfig(({ command, mode }) => {
  const env = loadEnv(mode, process.cwd(), 'VITE_');

  if (command === 'build') {
    const apiUrl = (env.VITE_API_URL || '').trim();

    if (apiUrl === '') {
      throw new Error(
        'VITE_API_URL is required for production builds. Set it to the deployed API origin before running npm run build.',
      );
    }

    let parsedUrl;

    try {
      parsedUrl = new URL(apiUrl);
    } catch {
      throw new Error('VITE_API_URL must be an absolute URL such as https://api.example.com.');
    }

    if (LOCAL_HOSTNAMES.has(parsedUrl.hostname)) {
      throw new Error(
        'VITE_API_URL must not point at a local development host in a production build.',
      );
    }

    if (parsedUrl.protocol !== 'https:') {
      // Not fatal (some private/staging deployments terminate TLS in front of
      // an internal HTTP origin), but production deployments should use HTTPS.
      console.warn(
        '[vite] VITE_API_URL does not use https. Production deployments should serve the API over HTTPS.',
      );
    }
  }

  return {
    plugins: [react()],
  };
});
