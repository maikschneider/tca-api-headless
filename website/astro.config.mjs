import { defineConfig, sharpImageService } from 'astro/config';

export default defineConfig({
  output: 'static',
  site: process.env.WEBSITE_SITE ?? 'https://maikschneider.github.io',
  base: process.env.WEBSITE_BASE ?? '/tca-api-headless/',
  trailingSlash: 'always',
  build: { format: 'directory', inlineStylesheets: 'always' },
  // AVIF looks like WebP 75 at a lower setting, with fewer bytes.
  image: { service: sharpImageService({ avif: { quality: 60 }, webp: { quality: 75 }, jpeg: { quality: 75 } }) },
});
