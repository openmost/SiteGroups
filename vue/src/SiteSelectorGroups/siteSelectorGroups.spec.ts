/*!
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

import {
  beforeEach, describe, expect, it, vi,
} from 'vitest';

const fetchMock = vi.hoisted(() => vi.fn());
const matomoMock = vi.hoisted(() => ({
  idSite: 1,
  helper: { htmlDecode: (value: string) => value },
  siteGroupsFavicons: false,
  siteGroupsSiteIds: false,
}));

vi.mock('CoreHome', () => ({
  translate: (key: string, ...values: string[]) => [key, ...values].join(' '),
  Matomo: matomoMock,
  AjaxHelper: { fetch: fetchMock },
}));

const flush = () => new Promise((resolve) => { setTimeout(resolve, 10); });

interface SiteRow {
  idsite: number;
  name: string;
  group?: string;
}

// markup rendered by the core SiteSelector, names prefixed with their group by SitesStore
function siteRowHtml({ idsite, name, group }: SiteRow) {
  const label = group ? `[${group}] ${name}` : name;
  return '<li class="mtm-dropdownPanel__menuItem">'
    + `<a class="mtm-dropdownPanel__menuLink" href="?module=CoreHome&idSite=${idsite}#?idSite=${idsite}" title="${label}">`
    + `<span class="mtm-dropdownPanel__menuLabel">${label}</span></a></li>`;
}

function render(sites: SiteRow[]) {
  document.body.innerHTML = '<div class="siteSelector piwikSelector expanded">'
    + '<div class="mtm-dropdownPanel"><div class="mtm-dropdownPanel__search"><input></div>'
    + `<ul class="mtm-dropdownPanel__menu">${sites.map(siteRowHtml).join('')}`
    + '<li class="mtm-dropdownPanel__menuItem"><a class="mtm-dropdownPanel__menuLink" href="?module=MultiSites&idSite=1">'
    + '<span class="mtm-dropdownPanel__menuLabel">All websites</span></a></li>'
    + '</ul></div></div>';

  fetchMock.mockImplementation((params: Record<string, string>) => {
    if (params.method === 'SiteGroups.getFavicons') {
      return Promise.resolve(params.idSites.split(',').map((idsite) => ({
        idsite: Number(idsite),
        favicon: idsite === '2' ? 'data:image/png;base64,AAAA' : null,
        queued: false,
      })));
    }
    return Promise.resolve(sites.map(({ idsite, group }) => ({ idsite, group: group || '' })));
  });
}

function visualList() {
  const ul = document.querySelector('.mtm-dropdownPanel__menu')!;
  return Array.from(ul.children)
    .map((li) => li as HTMLElement)
    .sort((a, b) => Number(a.style.order) - Number(b.style.order))
    .map((li) => {
      const prefix = li.classList.contains('sitegroups-header') ? '#' : '';
      const hidden = li.hasAttribute('data-sitegroups-collapsed') ? ' (collapsed)' : '';
      const text = li.classList.contains('sitegroups-header')
        ? li.querySelector('.sitegroups-header__label')!.textContent
        : li.textContent;
      return `${prefix}${text}${hidden}`;
    });
}

describe('siteSelectorGroups', () => {
  beforeEach(() => {
    vi.resetModules();
    fetchMock.mockReset();
    matomoMock.siteGroupsFavicons = false;
    matomoMock.siteGroupsSiteIds = false;
    window.localStorage.clear();
    // a new <body>: the observers of the modules imported by previous tests watch the old one
    document.documentElement.replaceChild(document.createElement('body'), document.body);
  });

  it('lists the websites by group, ungrouped ones and "All websites" last', async () => {
    render([
      { idsite: 1, name: 'Zeta' },
      { idsite: 2, name: 'Lazuli', group: 'Agences' },
      { idsite: 3, name: 'Beta', group: 'Brands' },
      { idsite: 4, name: 'Alpha', group: 'Agences' },
    ]);

    await import('./siteSelectorGroups');
    await flush();

    expect(visualList()).toEqual([
      '#Agences', 'Alpha', 'Lazuli', '#Brands', 'Beta', '#SiteGroups_Ungrouped', 'Zeta', 'All websites',
    ]);
    expect(document.querySelector('a[title="Lazuli"]')).not.toBeNull();
    expect(document.querySelector('.sitegroups-header__count')!.textContent).toBe('2');
  });

  it('does not add headers when no website has a group', async () => {
    render([{ idsite: 1, name: 'Zeta' }, { idsite: 2, name: 'Alpha' }]);

    await import('./siteSelectorGroups');
    await flush();

    expect(document.querySelectorAll('.sitegroups-header')).toHaveLength(0);
    expect(visualList()).toEqual(['Alpha', 'Zeta', 'All websites']);
  });

  it('collapses the groups of large lists except the current website group, and remembers toggles', async () => {
    const sites: SiteRow[] = [{ idsite: 1, name: 'Current', group: 'Mine' }];
    for (let idsite = 2; idsite <= 11; idsite += 1) {
      sites.push({ idsite, name: `Site ${idsite}`, group: 'Others' });
    }
    render(sites);

    await import('./siteSelectorGroups');
    await flush();

    expect(visualList()[0]).toBe('#Mine');
    expect(visualList()[1]).toBe('Current');
    expect(visualList()[3]).toBe('Site 10 (collapsed)');

    const othersToggle = document.querySelector<HTMLElement>('[data-sitegroups-key="others"] button')!;
    expect(othersToggle.getAttribute('aria-expanded')).toBe('false');

    othersToggle.click();
    await flush();

    expect(othersToggle.getAttribute('aria-expanded')).toBe('true');
    expect(visualList()[3]).toBe('Site 10');
    expect(JSON.parse(window.localStorage.getItem('SiteGroups.expandedGroups')!)).toEqual({ others: true });
  });

  it('decorates again when Vue patches a label, keeping the search highlight', async () => {
    render([{ idsite: 2, name: 'Lazuli', group: 'Agences' }]);

    await import('./siteSelectorGroups');
    await flush();

    const label = document.querySelector<HTMLElement>('.mtm-dropdownPanel__menuLabel')!;
    label.innerHTML = '[Agences] <span class="mtm-dropdownPanel__searchMatch">Laz</span>uli';
    await flush();

    expect(label.textContent).toBe('Lazuli');
    expect(label.querySelector('.mtm-dropdownPanel__searchMatch')!.textContent).toBe('Laz');
  });

  it('removes the group prefix when the search highlight changed its casing', async () => {
    render([{ idsite: 9, name: 'Blog Voyages', group: 'Médias' }]);

    await import('./siteSelectorGroups');
    await flush();

    // the core shows the matched part with the casing typed in the search
    const label = document.querySelector<HTMLElement>('.mtm-dropdownPanel__menuLabel')!;
    label.innerHTML = '[<span class="mtm-dropdownPanel__searchMatch">mé</span>dias] Blog Voyages';
    await flush();

    expect(label.textContent).toBe('Blog Voyages');
  });

  it('loads the favicons of the rows on screen in one request', async () => {
    matomoMock.siteGroupsFavicons = true;
    render([
      { idsite: 1, name: 'Zeta' },
      { idsite: 2, name: 'Lazuli', group: 'Agences' },
    ]);

    await import('./siteSelectorGroups');
    await flush();

    const ul = document.querySelector<HTMLElement>('.mtm-dropdownPanel__menu')!;
    expect(ul.classList.contains('sitegroups-favicons')).toBe(true);

    const faviconCalls = fetchMock.mock.calls.filter(([params]) => params.method === 'SiteGroups.getFavicons');
    expect(faviconCalls).toHaveLength(1);
    expect(faviconCalls[0][0].idSites.split(',').sort()).toEqual(['1', '2']);

    const withFavicon = ul.querySelector<HTMLElement>('a[data-sitegroups-id="2"]')!;
    expect(withFavicon.style.getPropertyValue('--sitegroups-favicon')).toBe('url("data:image/png;base64,AAAA")');

    const withoutFavicon = ul.querySelector<HTMLElement>('a[data-sitegroups-id="1"]')!;
    // no variable: the stylesheet shows its neutral globe
    expect(withoutFavicon.style.getPropertyValue('--sitegroups-favicon')).toBe('');

    const allWebsites = ul.querySelector<HTMLElement>('a[href^="?module=MultiSites"]')!;
    expect(allWebsites.style.getPropertyValue('--sitegroups-favicon')).toBe('');
  });

  it('does not load the favicons of collapsed groups', async () => {
    matomoMock.siteGroupsFavicons = true;
    render(Array.from({ length: 12 }, (_, index) => ({
      idsite: index + 2,
      name: `Site ${index + 2}`,
      group: index < 6 ? 'Agences' : 'Brands',
    })));

    await import('./siteSelectorGroups');
    await flush();

    const requested = fetchMock.mock.calls
      .filter(([params]) => params.method === 'SiteGroups.getFavicons')
      .flatMap(([params]) => params.idSites.split(','));
    expect(requested).toEqual([]);
  });

  it('shows neither favicons nor ids when both settings are off', async () => {
    render([{ idsite: 2, name: 'Lazuli', group: 'Agences' }]);

    await import('./siteSelectorGroups');
    await flush();

    const ul = document.querySelector<HTMLElement>('.mtm-dropdownPanel__menu')!;
    expect(ul.classList.contains('sitegroups-favicons')).toBe(false);
    expect(ul.classList.contains('sitegroups-ids')).toBe(false);
    expect(ul.querySelector<HTMLElement>('a[data-sitegroups-id="2"]')!.style.getPropertyValue('--sitegroups-favicon')).toBe('');
    expect(fetchMock.mock.calls.filter(([params]) => params.method === 'SiteGroups.getFavicons')).toHaveLength(0);
  });

  it('shows the website ids when the setting is on', async () => {
    matomoMock.siteGroupsSiteIds = true;
    render([{ idsite: 2, name: 'Lazuli', group: 'Agences' }]);

    await import('./siteSelectorGroups');
    await flush();

    const ul = document.querySelector<HTMLElement>('.mtm-dropdownPanel__menu')!;
    expect(ul.classList.contains('sitegroups-ids')).toBe(true);
    expect(ul.classList.contains('sitegroups-favicons')).toBe(false);
  });
});
