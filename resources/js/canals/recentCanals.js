/**
 * Naposledy pozreté kanály, uložené len v tomto prehliadači — nič sa neposiela
 * na server a netreba účet. Rovnaká logika ako modul „Koho hľadáte“ na portáli
 * Event. Kanál zapíše detail jeho príspevku aj stránka kanála.
 */

const KEY = 'recent_views:canals';
const SHOWN = 3;
// Pamätá sa viac, než sa ukazuje, aby kanál nestratil počet dní len preto,
// že si medzitým niekto pozrel tri iné.
const STORED = 12;

function read() {
    try {
        const raw = JSON.parse(localStorage.getItem(KEY) ?? '[]');
        return Array.isArray(raw)
            ? raw.filter((v) => Number.isInteger(v?.id) && typeof v?.title === 'string')
            : [];
    } catch {
        // Poškodený alebo nedostupný localStorage (privátny režim) nesmie zhodiť stránku.
        return [];
    }
}

function write(items) {
    try {
        localStorage.setItem(KEY, JSON.stringify(items));
    } catch {
        /* bez úložiska história jednoducho neprežije obnovenie stránky */
    }
}

/**
 * Najviac `limit` položiek od najnovšej. „Domáci“ kanál — ten, ku ktorému sa
 * návštevník vracal vo viacerých dňoch — stojí prvý a nevypadne nikdy.
 */
function pick(items, limit) {
    const home = items.reduce((best, item) => (item.days > (best?.days ?? 1) ? item : best), undefined);
    const rest = items.filter((item) => item !== home);

    return home ? [home, ...rest.slice(0, limit - 1)] : rest.slice(0, limit);
}

export function rememberCanal({ id, title }, now = new Date()) {
    const items = read();
    const previous = items.find((item) => item.id === id);
    const today = now.toDateString();
    const entry = {
        id,
        title,
        // Obnovenie stránky ani klikanie v ten istý deň z kanála domáci nerobí.
        days: (previous?.days ?? 0) + (previous?.lastDay === today ? 0 : 1),
        lastDay: today,
    };
    const next = [entry, ...items.filter((item) => item.id !== id)];
    const kept = new Set(pick(next, STORED));

    write(next.filter((item) => kept.has(item)));
}

export function forgetCanal(id) {
    write(read().filter((item) => item.id !== id));
}

export function recentCanals() {
    return pick(read(), SHOWN);
}

/** Zapíše kanál, ktorý stránka nesie v `data-recent-canal`. */
export function initRecentCanal() {
    const node = document.querySelector('[data-recent-canal]');
    if (!node) return;

    rememberCanal({ id: Number(node.dataset.recentCanal), title: node.dataset.recentTitle });
}
