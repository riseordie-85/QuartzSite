// Defines what a Quartz app page needs. Each Markdown file in src/content/apps/
// is checked against this schema at build time, so a typo shows up as a clear error.
import { defineCollection } from 'astro:content';
import { glob } from 'astro/loaders';
import { z } from 'astro/zod';

const apps = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/apps' }),
  schema: z.object({
    name: z.string(),
    tagline: z.string(),
    // Short line used in the app list on the home page.
    summary: z.string(),
    status: z.enum(['released', 'beta', 'in-development', 'planned']),
    // Which stone color the app uses. Also decides which crystal facet it lights.
    // 'core' is the orbment's center stone: Quartz Calibrator, which ties the apps together.
    stone: z.enum(['rose', 'citrine', 'blue', 'amethyst', 'aventurine', 'clear', 'topaz', 'core']),
    // Position in the app list and on the crystal (1–7).
    order: z.number(),
    // The center stone of the orbment rather than one of its sockets.
    core: z.boolean().default(false),
    platforms: z.array(z.enum(['phone', 'fold', 'tablet', 'e-reader', 'windows', 'mac', 'linux'])).default([]),
    // Public GitHub repo with the source code, as "owner/name". Shows a source link.
    // Leave it out for private repos, so visitors don't hit a 404.
    repo: z.string().optional(),
    // Public GitHub repo whose releases hold the downloads. Defaults to `repo`.
    // Use this when the code is private: publish releases to a public repo instead.
    releases: z.string().optional(),
    // What the download box offers: an Android APK, a firmware file, a desktop app, or nothing yet.
    download: z.enum(['apk', 'firmware', 'desktop', 'none']).default('none'),
    minAndroid: z.string().optional(),
    // Path under /public, e.g. /icons/notes.png. Falls back to a drawn Q mark.
    icon: z.string().optional(),
    features: z
      .array(
        z.object({
          title: z.string(),
          text: z.string(),
          planned: z.boolean().default(false),
        }),
      )
      .default([]),
    privacy: z.array(z.string()).default([]),
    screenshots: z
      .array(
        z.object({
          src: z.string(),
          alt: z.string(),
          device: z.enum(['phone', 'fold', 'tablet']).default('phone'),
        }),
      )
      .default([]),
    // Guided tours: a device on the table that steps through screenshots with a
    // sheet of text beside it. Files live in public/<dir>/: scene.jpg,
    // device.webp, each slide's image, plus intro.mp4 and intro-poster.jpg with
    // `intro`, and shadow.webp. See src/components/Showcase.astro.
    showcases: z
      .array(
        z.object({
          dir: z.string(),
          kind: z.enum(['eink', 'phone']).default('eink'),
          intro: z.boolean().default(false),
          title: z.string().optional(),
          slides: z.array(
            z.object({
              title: z.string(),
              // Blank lines start a new paragraph.
              text: z.string(),
              image: z.string(),
              alt: z.string(),
            }),
          ),
        }),
      )
      .default([]),
    // Screenshot slots to show as placeholders until real ones are added.
    screenshotSlots: z.array(z.enum(['phone', 'fold', 'tablet'])).default([]),
    // A highlighted panel after the screenshots that points somewhere else, like Read-Along's
    // link to Quartz Calibrator. Text can use **bold** and [links](url).
    callout: z
      .object({
        title: z.string(),
        text: z.string(),
        icon: z.enum(['read-along']).optional(),
        links: z.array(z.object({ label: z.string(), href: z.string(), primary: z.boolean().default(false) })),
      })
      .optional(),
    // A step-by-step guide shown after the features, e.g. how to make a Read-Along map.
    // Steps and notes can use **bold** and [links](url).
    guide: z
      .object({
        title: z.string(),
        steps: z.array(z.object({ title: z.string(), text: z.string() })),
        notes: z.array(z.string()).default([]),
      })
      .optional(),
    support: z
      .object({
        kofi: z.string().optional(),
        charity: z.object({ name: z.string(), url: z.string() }).optional(),
      })
      .optional(),
  }),
});

export const collections = { apps };
