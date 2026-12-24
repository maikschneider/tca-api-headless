# Publishing the website

**Option A is live:** every push to `main` deploys the tested `/tca-api-headless/` build to GitHub Pages at <https://maikschneider.github.io/tca-api-headless/>. The `Website` workflow builds and tests the site on TYPO3 13.4 and 14.3, uploads each `/tca-api-headless/` build as the workflow artifact `website-dist-<version>` and, outside pull requests, the 14.3 build as the Pages artifact that the `deploy` job publishes from `main`. Options B and C stay documented for a later move.

The build output is plain static files: `index.html` per route, `404.html`, `.nojekyll`, `sitemap.xml`, assets under `_astro/`, downloads under `files/`, recorded JSON under `proofs/`, the OpenAPI documents under `contracts/`, and the search index under `pagefind/` with its dialog module `search.js` (WebAssembly and binary index fragments, fetched by the browser only when search opens; any static host serves them). No server code runs. Two variables decide where it works:

| Variable | Project page (default) | Custom domain |
| --- | --- | --- |
| `WEBSITE_SITE` | `https://maikschneider.github.io` | `https://<domain>` |
| `WEBSITE_BASE` | `/tca-api-headless/` | `/` |

`WEBSITE_SITE` makes canonical, hreflang, Open Graph and sitemap URLs absolute; a build for one origin must not be served from another.

## Before any option

- [x] Imprint and Privacy (pages 2008 and 2018, both languages) hold the real text in the TYPO3 content. Change them in TYPO3, then `ddev website-export` and commit `website/typo3/`. The privacy text states that the site loads nothing from other origins; re-check it when adding fonts, embeds or analytics.
- [x] Origin: `maikschneider.github.io/tca-api-headless/`.
- [x] Deploy on every push to `main`. The `Website` workflow also has a `workflow_dispatch` trigger.

## Option A: GitHub Pages, project page (live)

URL: `https://maikschneider.github.io/tca-api-headless/`. There is no `maikschneider.github.io` user site, so nothing redirects the project page to another domain.

Setup, as done:

1. Pages source *GitHub Actions* (`gh api -X POST repos/maikschneider/tca-api-headless/pages -f build_type=workflow`). This creates the `github-pages` environment; no branch is needed.
2. The `website` job of `.github/workflows/website.yml` uploads the tested, extracted 14.3 project build with `actions/upload-pages-artifact@v5` (`path: var/website/project`, not in pull requests). The `deploy` job runs `actions/deploy-pages@v5` for pushes to `main` (`if: github.ref == 'refs/heads/main' && github.event_name != 'pull_request'`) once both `website` legs and `parity` passed, with job-level `pages: write` and `id-token: write`, the `github-pages` environment and the `pages` concurrency group (one deployment at a time; a running one is never cancelled). The workflow keeps `permissions: contents: read` at the top. The Pages artifact leaves out dotfiles such as `.nojekyll`; an Actions deployment runs no Jekyll, so it isn't needed.
3. Environment `github-pages` → deployment branches: `main` only.

For manual publishing only, change the `if:` of the deploy job to `github.ref == 'refs/heads/main' && github.event_name == 'workflow_dispatch'` and start it with **Actions → Website → Run workflow** on `main`.

Rollback: re-run **all jobs** of an older successful run that deployed: a `main` push, or with manual-only publishing a `workflow_dispatch` run (a re-run keeps its original event). It rebuilds that revision from its own fixture and deploys it. Re-running just the `deploy` job needs that run's Pages artifact (`retention-days`, default 1 day). GitHub allows re-runs for 30 days; for older revisions, revert the change in a new commit on `main`, which push-triggered publishing deploys and manual-only publishing deploys after **Run workflow** on `main`.

Take the site down: `gh api -X DELETE repos/maikschneider/tca-api-headless/pages`. This removes the Pages configuration, so later `main` runs can't republish the site. Settings → Pages → *Unpublish site* only removes the current deployment; the next push to `main` publishes again. Turning it on again is step 1 plus a new run on `main`.

## Option B: GitHub Pages with a custom domain

1. Verify the domain first: **profile Settings → Pages → Add a domain**, add the TXT record it shows, wait for *Verified*. This prevents takeover of the domain by other repositories.
2. Do steps 1–2 of option A, but upload the root build (`var/website/root` instead of `var/website/project`) and give the `website` job the domain as origin, so both builds and both smoke runs use it:

    ```yaml
      website:
        env:
          WEBSITE_SITE: https://<domain>
    ```

3. Merge; the run's `deploy` job must succeed. Until step 4, the `github.io` URL serves the root build under the wrong base, so don't link it.
4. **Settings → Pages → Custom domain: `<domain>` → Save.** With an Actions deployment no `CNAME` file is needed (an existing one is ignored).
5. DNS at the registrar, after step 4:
    - Subdomain (`www.<domain>`, `tca-api-headless.<domain>`): `CNAME` to `maikschneider.github.io`.
    - Apex (`<domain>`): `A` records `185.199.108.153`, `185.199.109.153`, `185.199.110.153`, `185.199.111.153`; optionally `AAAA` `2606:50c0:8000::153` to `2606:50c0:8003::153`. Or an `ALIAS`/`ANAME` to `maikschneider.github.io`. No wildcard records.
6. Check with `dig <domain> +noall +answer`, wait for the certificate, then tick **Enforce HTTPS**. Open `https://<domain>/` and `https://<domain>/nope/` (the site's 404 page).

Removing the custom domain later: remove it under Settings → Pages *before* deleting the DNS records, never the other way round.

## Option C: another static host

Any host that serves files and a custom 404 works. Build with that host's origin and base, then upload the directory:

| Host | 404 | Deploy the built directory |
| --- | --- | --- |
| Cloudflare Pages | uses `404.html` automatically | `bunx wrangler pages deploy var/website/root --project-name tca-api-headless` (secret `CLOUDFLARE_API_TOKEN`) |
| Netlify | uses `404.html` automatically | `bunx netlify-cli deploy --dir var/website/root --prod` (secret `NETLIFY_AUTH_TOKEN`, `NETLIFY_SITE_ID`) |
| Own web server | `ErrorDocument 404 /404.html` (Apache) or `error_page 404 /404.html;` (nginx) | `rsync -a var/website/root/ <user>@<host>:<releases>/<build>/` into a new directory per build, then swap the docroot symlink (below) |

These need an account, a token as repository secret and an extra workflow step; the TYPO3 build itself stays in the `Website` job. Serve text files gzip- or brotli-compressed: the Lighthouse budget assumes it (see `scripts/serve.ts`).

Rollback on an own web server: upload every build into its own release directory and point the document root at a symlink `current`. Deploy and roll back by swapping that symlink atomically (`ln -sfn <releases>/<build> current.next && mv -T current.next current`; `-f` replaces a staging link an interrupted swap left behind), keeping the previous release. `bun run rollback` drills exactly this in CI (see [README.md](README.md#rollback-drill)). Cloudflare Pages and Netlify roll back to an earlier deployment in their dashboards.

## What stays the same for every option

- The site is rebuilt from the TYPO3 fixture in CI, never from a local build.
- `website/` stays out of the extension package (`.gitattributes`, `packaging_exclude.php`).
- No tag, release or version bump is involved in publishing the site.
