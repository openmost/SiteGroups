/*!
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

import { AjaxHelper } from 'CoreHome';

export interface SiteFavicon {
  idsite: number;
  favicon: string | null;
  queued: boolean;
}

// Favicons of the websites shown so far, as data URIs (null: the website has none). They are
// requested in one API call for all the rows on screen, never one request per website.
class FaviconsStore {
  private favicons = new Map<string, string | null>();

  private request: Promise<boolean> | null = null;

  has(idSite: string): boolean {
    return this.favicons.has(idSite);
  }

  // icons known without a request, the roll-up and mobile app icons sent with the groups
  set(idSite: string, favicon: string): void {
    this.favicons.set(idSite, favicon);
  }

  get(idSite: string): string | null {
    return this.favicons.get(idSite) ?? null;
  }

  // resolves true when new favicons are known, a single request runs at a time
  load(idSites: string[]): Promise<boolean> {
    if (this.request) {
      return this.request.then(() => false);
    }

    const missing = [...new Set(idSites)].filter((idSite) => !this.favicons.has(idSite));
    if (!missing.length) {
      return Promise.resolve(false);
    }

    this.request = AjaxHelper.fetch<SiteFavicon[]>({
      method: 'SiteGroups.getFavicons',
      idSites: missing.join(','),
      filter_limit: '-1',
    }).then((response) => {
      // a queued favicon is fetched in the background, it shows from the next page load
      missing.forEach((idSite) => this.favicons.set(idSite, null));
      (Array.isArray(response) ? response : []).forEach((site) => {
        this.favicons.set(`${site.idsite}`, site.favicon || null);
      });
      return true;
    }).catch(() => {
      // websites without an answer keep the globe until the next page load
      missing.forEach((idSite) => this.favicons.set(idSite, null));
      return true;
    }).finally(() => {
      this.request = null;
    });

    return this.request;
  }
}

export default new FaviconsStore();
