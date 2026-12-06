{{-- Spoločná paleta a stavebné prvky verejnej časti. Pôvodne žili priamo
     v layoute článku; odkedy rovnaký vzhľad nosí aj úvodná stránka, stoja
     na jednom mieste a oba layouty ich len vložia. Špecifiká článku
     (ar-prose, ar-player, ar-progress) ostávajú v layouts/article. --}}
<style nonce="{{ csp_nonce() }}">
    :root {
        --ar-paper:       #f6f6f7;
        --ar-paper-deep:  #ececee;
        --ar-ink:         #101828;
        --ar-ink-soft:    #545a67;
        --ar-line:        #e3e4e8;
        /* Tlmený text (popisy, meta, poznámky). Svetlejšie sivé (#9ca3af,
           #b6bac3) na bielej nedávajú ani 3 : 1, táto drží AA (4,8 : 1). */
        --ar-muted:       #6b7280;
        --ar-accent:      #b91c1c;
        --ar-accent-soft: #fdf1f1;
        /* Zložky akcentu zvlášť: mriežka archívu mieša jeho odtiene cez
           rgba(), a do tej sa hotová hex hodnota nedá vložiť. */
        --ar-accent-rgb:  185, 28, 28;
    }

    .ar-body {
        background-color: var(--ar-paper);
        color: var(--ar-ink);
        font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
    }

    /* Nadpisy a čísla — úzke, bezpätkové, s tesným prestrkom. */
    .ar-display {
        font-family: Inter, system-ui, -apple-system, sans-serif;
        letter-spacing: -.022em;
    }

    /* Nadradený štítok nad titulkom (názov kanála, sekcie). */
    .ar-kicker {
        font-size: .75rem;
        font-weight: 700;
        letter-spacing: .12em;
        text-transform: uppercase;
        color: var(--ar-accent);
    }

    .ar-card {
        background: #fff;
        border: 1px solid var(--ar-line);
        transition: box-shadow .2s ease, transform .2s ease, border-color .2s ease;
    }
    .ar-card:hover {
        border-color: #cfd2da;
        box-shadow: 0 18px 40px -30px rgba(16, 24, 40, .6);
        transform: translateY(-2px);
    }

    /* Náhrada obrázka pri príspevkoch bez fotky aj bez avatara kanála. */
    .ar-noimage {
        background: linear-gradient(135deg, var(--ar-paper-deep), #f7f7f8);
        color: #b3b7c0;
    }

    /* Náhľad karty. Pomer drží mriežku zarovnanú aj keď náhľady prídu
       v rôznych rozmeroch — a pri lazysizes rezervuje miesto ešte pred
       stiahnutím obrázka, takže mriežka pri načítaní neposkakuje. */
    .ar-thumb {
        display: block;
        width: 100%;
        aspect-ratio: 16 / 9;
        object-fit: cover;
        background: var(--ar-paper-deep);
        transition: transform .35s ease;
    }
    .ar-card:hover .ar-thumb { transform: scale(1.04); }

    /* Pás krátkych videí na titulke: jeden riadok kariet na výšku, posúva sa
       do strany. Karta orezaná okrajom napovedá, že pás pokračuje. */
    .ar-shorts {
        display: flex;
        gap: .75rem;
        overflow-x: auto;
        scroll-snap-type: x mandatory;
        scrollbar-width: none;
    }
    .ar-shorts::-webkit-scrollbar { display: none; }
    .ar-short {
        flex: 0 0 9rem;
        min-width: 0;
        scroll-snap-align: start;
    }
    @media (min-width: 768px) {
        .ar-short { flex-basis: 10.5rem; }
    }
    .ar-short__frame {
        position: relative;
        display: block;
        aspect-ratio: 9 / 16;
        overflow: hidden;
        border-radius: .75rem;
        background: var(--ar-paper-deep);
    }
    .ar-short__frame img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform .35s ease;
    }
    .ar-short a:hover img { transform: scale(1.04); }

    /* Prehrávač krátkych videí v okne nad titulkou. */
    .ar-shortbox {
        width: min(92vw, calc((100dvh - 8rem) * 9 / 16));
        max-height: 100dvh;
        margin: auto;
        padding: 0;
        border: 0;
        border-radius: .75rem;
        background: #000;
        color: #fff;
        overflow: visible;
    }
    .ar-shortbox::backdrop { background: rgba(0, 0, 0, .8); }
    .ar-shortbox__video { aspect-ratio: 9 / 16; border-radius: .75rem .75rem 0 0; overflow: hidden; }
    .ar-shortbox__video iframe { width: 100%; height: 100%; border: 0; display: block; }
    .ar-shortbox__bar { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .5rem .75rem; font-size: .8rem; }
    .ar-shortbox__bar a { text-decoration: underline; white-space: nowrap; }
    .ar-shortbox button {
        width: 2.5rem; height: 2.5rem; border-radius: 9999px; border: 0;
        background: rgba(255, 255, 255, .15); color: #fff; cursor: pointer; font-size: 1.25rem;
    }
    .ar-shortbox button:hover { background: rgba(255, 255, 255, .3); }
    .ar-shortbox button[hidden] { display: none; }
    .ar-shortbox__close { position: absolute; top: .5rem; right: .5rem; z-index: 1; background: rgba(0, 0, 0, .6) !important; }
    .ar-shortbox__prev, .ar-shortbox__next { position: absolute; top: 50%; transform: translateY(-50%); }
    .ar-shortbox__prev { left: -3.25rem; }
    .ar-shortbox__next { right: -3.25rem; }
    @media (max-width: 640px) {
        .ar-shortbox__prev, .ar-shortbox__next { top: auto; bottom: 3.6rem; background: rgba(0, 0, 0, .6) !important; transform: none; }
        .ar-shortbox__prev { left: .5rem; }
        .ar-shortbox__next { right: .5rem; }
    }

    /* Titulky v kartách musia končiť na pevnom počte riadkov, inak dlhý
       názov roztiahne jednu bunku mriežky nad ostatné. */
    .ar-clamp-2,
    .ar-clamp-3 {
        display: -webkit-box;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .ar-clamp-2 { -webkit-line-clamp: 2; }
    .ar-clamp-3 { -webkit-line-clamp: 3; }

    /* Prepínač výpisu (najnovšie / odporúčané / trend / najsledovanejšie). */
    .ar-tab {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        border: 1px solid var(--ar-line);
        border-radius: 9999px;
        background: #fff;
        padding: .4rem .85rem;
        font-size: .8125rem;
        font-weight: 500;
        color: var(--ar-ink-soft);
        white-space: nowrap;
        transition: border-color .15s ease, color .15s ease, background-color .15s ease;
    }
    .ar-tab:hover {
        border-color: #cfd2da;
        color: var(--ar-ink);
    }
    .ar-tab--on {
        background: var(--ar-accent-soft);
        border-color: #f3c9c9;
        color: var(--ar-accent);
        font-weight: 600;
    }
    /* Na dotykových displejoch 34 px vysoké prepínače nestačia na prst. */
    @media (pointer: coarse) {
        .ar-tab { min-height: 2.75rem; }
        .ar-viewbar__icon { width: 2.75rem; height: 2.75rem; }
    }

    /* „Načítať ďalšie príspevky" pod výpisom — prepínač, len väčší. */
    .ar-more {
        padding: .65rem 1.4rem;
        font-size: .875rem;
        font-weight: 600;
        color: var(--ar-ink);
    }

    /* Hľadanie vedľa prepínača. Zabalené do vlastných tried, lebo šírka sa
       mení podľa fokusu — v Tailwinde by to bola zhluk arbitrárnych variantov.
       Trieda ar-search--open drží pole roztiahnuté, keď sa už hľadalo. */
    .ar-search {
        position: relative;
        flex: 0 0 auto;
    }
    .ar-search input {
        width: 11.5rem; /* „Hľadať v článkoch" sa pri 9,5 rem orezalo. */
        border: 1px solid var(--ar-line);
        border-radius: 9999px;
        background: #fff;
        padding: .4rem 2.25rem .4rem .9rem;
        font-size: .8125rem;
        color: var(--ar-ink);
        outline: none;
        transition: width .28s ease, border-color .15s ease;
    }
    .ar-search input::placeholder { color: #6b7280; }
    .ar-search input:focus,
    .ar-search--open input {
        width: 16rem;
        border-color: var(--ar-accent);
    }
    /* Na úzkych displejoch by roztiahnuté pole pretieklo z riadka. */
    @media (max-width: 480px) {
        .ar-search { flex: 1 1 100%; }
        .ar-search input,
        .ar-search input:focus,
        .ar-search--open input { width: 100%; }
    }
    .ar-search button {
        position: absolute;
        top: 0;
        right: 0;
        bottom: 0;
        display: flex;
        width: 2.25rem;
        align-items: center;
        justify-content: center;
        color: #6b7280;
        transition: color .15s ease;
    }
    .ar-search button:hover { color: var(--ar-accent); }

    /* Lišta prepínačov s hľadaním na úvodnej stránke. Na desktope sa správa
       ako obyčajný zalamovaný riadok; pod 640 px drží jediný riadok —
       prepínače sa posúvajú do strany a hľadanie je ikona, ktorá po ťuknutí
       (trieda is-searching) nahradí prepínače poľom cez celú šírku. */
    .ar-viewbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .5rem;
    }
    .ar-viewbar__tabs {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
    }
    .ar-viewbar > .ar-search { margin-left: auto; }
    .ar-viewbar__icon {
        display: none;
        flex: 0 0 auto;
        width: 2.1rem;
        height: 2.1rem;
        align-items: center;
        justify-content: center;
        border: 1px solid var(--ar-line);
        border-radius: 9999px;
        background: #fff;
        font-size: .8125rem;
        color: var(--ar-ink-soft);
    }
    .ar-viewbar__icon:hover { color: var(--ar-accent); }

    @media (max-width: 639px) {
        .ar-viewbar { flex-wrap: nowrap; }
        .ar-viewbar__tabs {
            flex: 1 1 auto;
            min-width: 0;
            flex-wrap: nowrap;
            overflow-x: auto;
            scrollbar-width: none;
            /* Blednúci pravý okraj napovie, že riadok pokračuje. */
            -webkit-mask-image: linear-gradient(to right, #000 85%, transparent);
                    mask-image: linear-gradient(to right, #000 85%, transparent);
        }
        .ar-viewbar__tabs::-webkit-scrollbar { display: none; }
        .ar-viewbar > .ar-search { display: none; }
        .ar-viewbar__open { display: inline-flex; }

        .ar-viewbar.is-searching .ar-viewbar__tabs,
        .ar-viewbar.is-searching .ar-viewbar__open { display: none; }
        .ar-viewbar.is-searching > .ar-search {
            display: block;
            flex: 1 1 auto;
            margin-left: 0;
        }
        .ar-viewbar.is-searching .ar-search input { width: 100%; }
        .ar-viewbar.is-searching .ar-viewbar__close { display: inline-flex; }
    }

    /* ---- Rebríček v paneli "Naj z kanála" ------------------------------ */

    .ar-rank {
        flex: 0 0 1.25rem;
        font-family: Inter, system-ui, sans-serif;
        font-size: 1rem;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        line-height: 1.35;
        text-align: right;
        color: var(--ar-muted);
    }
    .ar-rank--first { color: var(--ar-accent); }

    /* ---- Čísla kanála v hlavičke profilu -------------------------------- */

    .ar-stat { border-left: 2px solid var(--ar-line); padding-left: .7rem; }
    .ar-stat__value {
        display: block;
        font-family: Inter, system-ui, sans-serif;
        font-size: 1.25rem;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        letter-spacing: -.02em;
        line-height: 1.15;
    }
    .ar-stat__label {
        display: block;
        margin-top: .1rem;
        font-size: .7rem;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #6b7280;
    }

    /* ---- Mriežka archívu ------------------------------------------------ */

    /* Rok na riadok, mesiac na stĺpec. Sýtosť políčka je podiel z najsilnejšieho
       mesiaca kanála, takže na jeden pohľad vidno, kedy sa v kanáli dialo
       najviac — a zároveň je to navigácia: políčko je odkaz na daný mesiac. */
    .ar-archive {
        display: grid;
        grid-template-columns: 2.35rem repeat(12, 1fr);
        gap: 2px;
        align-items: center;
    }
    .ar-archive__head {
        font-size: .55rem;
        font-weight: 600;
        text-align: center;
        color: #b6bac3;
    }
    .ar-archive__year {
        font-size: .7rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: var(--ar-ink-soft);
        transition: color .15s ease;
    }
    .ar-archive__year:hover { color: var(--ar-accent); }
    .ar-archive__year.is-on { color: var(--ar-accent); }

    .ar-month {
        display: block;
        aspect-ratio: 1 / 1;
        border-radius: 3px;
        background: var(--ar-paper-deep);
        transition: transform .12s ease, box-shadow .12s ease;
    }
    /* Mesiac bez príspevku ostáva prázdny, nesmie sa dať kliknúť. */
    .ar-month--empty { opacity: .55; }
    a.ar-month:hover {
        transform: scale(1.22);
        box-shadow: 0 0 0 1px #fff, 0 0 0 2px var(--ar-ink);
    }
    .ar-month.is-on { box-shadow: 0 0 0 1px #fff, 0 0 0 2px var(--ar-ink); }

    /* ---- Drobnosti ---------------------------------------------------- */

    .ar-rule { display: flex; align-items: center; gap: 1rem; }
    .ar-rule::after { content: ""; flex: 1; height: 1px; background: var(--ar-line); }

    .ar-link {
        background-image: linear-gradient(currentColor, currentColor);
        background-size: 0 1px;
        background-repeat: no-repeat;
        background-position: 0 100%;
        transition: background-size .25s ease;
    }
    .ar-link:hover { background-size: 100% 1px; }


    /* ---- Modlitebný múr ------------------------------------------------ */

    /* Tlačidlá múru. Staré .btn* z app.css nosia modrú administrácie, tu
       potrebujeme rovnaký akcent ako zvyšok verejnej časti. */
    .ar-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .45rem;
        border: 1px solid transparent;
        border-radius: 9999px;
        padding: .45rem 1rem;
        font-size: .8125rem;
        font-weight: 600;
        line-height: 1.2;
        white-space: nowrap;
        transition: background-color .15s ease, border-color .15s ease, color .15s ease;
    }
    .ar-btn--accent { background: var(--ar-accent); color: #fff; }
    .ar-btn--accent:hover { background: #9f1717; }
    .ar-btn--quiet {
        background: #fff;
        border-color: var(--ar-line);
        color: var(--ar-ink-soft);
    }
    .ar-btn--quiet:hover { border-color: var(--ar-accent); color: var(--ar-accent); }
    /* pointer-events, nie len opacity — inak by sa kliknutie na neaktívne
       stránkovanie prebublalo na kartu pod ním. */
    .ar-btn[disabled] { opacity: .35; pointer-events: none; }
    /* Nie je to odkaz ani akcia — len konštatovanie stavu. */
    .ar-btn--still { border-style: dashed; cursor: default; }
    .ar-btn--still:hover { border-color: var(--ar-line); color: var(--ar-ink-soft); }

    /* Štítky: počet modliacich sa, príznak vypočutej prosby. */
    .ar-badge {
        display: inline-flex;
        align-items: center;
        gap: .3rem;
        border: 1px solid transparent;
        border-radius: 9999px;
        padding: .1rem .5rem;
        font-size: .6875rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .ar-badge--count { background: var(--ar-paper-deep); color: var(--ar-ink-soft); }
    .ar-badge--ok { background: #ecfdf5; border-color: #a7f3d0; color: #047857; }
    .ar-badge--warn { background: #fffbeb; border-color: #fde68a; color: #b45309; }

    /* Kartička prosby — podklad a rám drží .ar-card, tu je len jej vnútro. */
    .ar-prayer__mark {
        display: grid;
        flex: 0 0 2.5rem;
        height: 2.5rem;
        place-items: center;
        border-radius: 9999px;
        background: var(--ar-accent-soft);
    }
    .ar-prayer__mark img { height: 1.4rem; width: auto; }

    .ar-prayer__meta {
        font-size: .75rem;
        color: #6b7280;
    }

    /* Vypočutá prosba dostane zelený prúžok namiesto pôvodného zeleného
       podkladu cez celú kartu, na ktorom sa text čítal ťažko. */
    .ar-prayer--ok { border-left: 3px solid #10b981; }
    .ar-prayer--ok .ar-prayer__mark { background: #ecfdf5; }

    /* Ponuka vlastníka nad kartou (upraviť/zmazať). */
    .ar-prayer__menu {
        position: absolute;
        right: 0;
        top: 1.75rem;
        z-index: 20;
        min-width: 9rem;
        overflow: hidden;
        border: 1px solid var(--ar-line);
        border-radius: .5rem;
        background: #fff;
        box-shadow: 0 18px 40px -24px rgba(16, 24, 40, .55);
    }
    .ar-prayer__menu button {
        display: block;
        width: 100%;
        padding: .5rem .75rem;
        text-align: left;
        font-size: .8125rem;
        color: var(--ar-ink-soft);
    }
    .ar-prayer__menu button:hover { background: var(--ar-paper); color: var(--ar-ink); }

    /* ---- Modálne okná múru --------------------------------------------- */

    .ar-modal {
        width: 100%;
        max-width: 34rem;
        overflow: hidden;
        border-radius: .75rem;
        background: #fff;
        box-shadow: 0 40px 80px -40px rgba(16, 24, 40, .7);
    }
    .ar-modal__head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
        border-bottom: 1px solid var(--ar-line);
        padding: 1rem 1.25rem;
    }
    .ar-modal__close {
        flex: 0 0 auto;
        color: #6b7280;
        line-height: 1;
        transition: color .15s ease;
    }
    .ar-modal__close:hover { color: var(--ar-accent); }

    .ar-label {
        display: block;
        margin-bottom: .25rem;
        font-size: .8125rem;
        font-weight: 600;
        color: var(--ar-ink);
    }
    .ar-field {
        width: 100%;
        border: 1px solid var(--ar-line);
        border-radius: .5rem;
        background: #fff;
        padding: .55rem .75rem;
        font-size: .9375rem;
        color: var(--ar-ink);
        outline: none;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .ar-field:focus {
        border-color: var(--ar-accent);
        box-shadow: 0 0 0 3px rgba(var(--ar-accent-rgb), .12);
    }
    .ar-hint { margin-top: .3rem; font-size: .75rem; color: var(--ar-muted); }
    /* Placeholder prehliadača (#9ca3af a svetlejší) nedával ani 3 : 1. */
    .ar-field::placeholder,
    .ar-dash .form-control::placeholder { color: var(--ar-muted); opacity: 1; }

    /* Výber súboru v štýle ostatných polí — natívne „Vybrať súbor" pôsobilo
       vedľa dropzone obrázkov článku ako z iného webu. */
    input[type="file"].ar-field { padding: .35rem; font-size: .8125rem; color: var(--ar-ink-soft); cursor: pointer; }
    input[type="file"].ar-field::file-selector-button {
        margin-right: .75rem;
        border: 1px solid var(--ar-line);
        border-radius: 9999px;
        background: var(--ar-paper);
        padding: .4rem .9rem;
        font: inherit;
        font-weight: 600;
        color: var(--ar-ink);
        cursor: pointer;
        transition: border-color .15s ease, color .15s ease;
    }
    input[type="file"].ar-field:hover::file-selector-button { border-color: var(--ar-accent); color: var(--ar-accent); }

    /* Obsah dashboardu a administrácie siaha aspoň po spodok okna — pri
       prázdnom výpise by inak pätička vyskočila do polovice obrazovky.
       3.5rem je výška hornej lišty (h-14 v navigation/main-menu). */
    .ar-screen { min-height: calc(100vh - 3.5rem); }
    @supports (min-height: 100svh) {
        .ar-screen { min-height: calc(100svh - 3.5rem); }
    }
    /* ---- Lišta filtrov -------------------------------------------------- */

    /* Prepínače vľavo, hľadanie vpravo. Samotné tlačidlá sú .ar-tab, tu je len
       ich rozloženie — aby lišta na mobile zalomila a hľadanie ostalo celé. */
    .ar-filters {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .5rem .75rem;
    }
    .ar-filters__set {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .4rem;
        min-width: 0;
    }
    .ar-filters__reset {
        font-size: .75rem;
        color: #6b7280;
        white-space: nowrap;
        transition: color .15s ease;
    }
    .ar-filters__reset:hover { color: var(--ar-accent); }

    /* ---- Nástenka profilu ----------------------------------------------- */

    /* Bočné menu nosí ešte indigo z pôvodného vzhľadu. Prepisuje sa len
       v rámci .ar-dash, aby ostatné stránky nástenky ostali nedotknuté. */
    /* Na úzkom displeji je menu vodorovný pás — inak by správca musel pred
       vlastným výpisom preskrolovať celú navigáciu. Do stĺpca sa skladá až
       tam, kde má stránka bočný panel (lg). */
    /* Podklad bočného panela — bez neho menu viselo priamo na sivej ploche. */
    .ar-dash__aside {
        align-self: start;
        padding: 1rem;
        border: 1px solid var(--ar-line);
        border-radius: .75rem;
        background: #fff;
    }
    @media (min-width: 1024px) {
        .ar-dash__aside { position: sticky; top: 1rem; }
    }
    /* Položky sa zalamujú, nie posúvajú: pri vodorovnom posune bez
       viditeľného posuvníka bolo na mobile vidieť len prvé dve a o zvyšku
       správca nevedel. */
    .ar-dash__menu {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .35rem;
    }
    @media (min-width: 640px) {
        .ar-dash__menu { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .ar-dash__menu { display: flex; flex-direction: column; gap: .15rem; }
    }
    .ar-dash__menu > a {
        display: flex;
        align-items: center;
        gap: .55rem;
        flex: 0 0 auto;
        width: auto;
        padding: .5rem .7rem;
        border: 1px solid transparent;
        border-radius: .5rem;
        min-width: 0;
        line-height: 1.25;
        background: transparent;
        font-size: .875rem;
        font-weight: 500;
        color: var(--ar-ink-soft);
        transition: background-color .15s ease, color .15s ease, border-color .15s ease;
    }
    .ar-dash__menu > a:hover { background: var(--ar-paper); border-color: var(--ar-line); color: var(--ar-ink); }
    .ar-dash__menu > a.bg-indigo-500,
    .ar-dash__menu > a[aria-current="page"] {
        background: var(--ar-accent-soft);
        border-color: #f3c9c9;
        color: var(--ar-accent);
        font-weight: 600;
    }
    @media (min-width: 1024px) {
        .ar-dash__menu > a { width: 100%; }
    }
    /* Nadpis skupiny v menu administrácie. V mriežke na mobile zaberá celý
       riadok, v stĺpci od lg je to len tichý štítok nad položkami. */
    .ar-dash__group {
        grid-column: 1 / -1;
        margin: .6rem 0 .1rem;
        padding-left: .7rem;
        font-size: .75rem;
        font-weight: 700;
        letter-spacing: .08em;
        text-transform: uppercase;
        color: var(--ar-muted);
    }

    /* Zbaliteľné menu formulárových stránok (components/dashboard/frame, fold). */
    .ar-dash__fold > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        cursor: pointer;
        list-style: none;
    }
    .ar-dash__fold > summary::-webkit-details-marker { display: none; }
    .ar-dash__fold-caret { transition: transform .15s ease; }
    .ar-dash__fold[open] .ar-dash__fold-caret { transform: rotate(180deg); }
    @media (min-width: 1024px) {
        .ar-dash__fold > summary { pointer-events: none; cursor: default; }
        .ar-dash__fold-caret { display: none; }
    }

    .ar-dash__menu svg,
    .ar-dash__menu i { flex: 0 0 auto; width: 1rem; height: 1rem; }

    /* Riadok kanála. Podklad a rám drží .ar-card, tu je len jeho vnútro. */

    /* Prúžok pri kanáli, do ktorého sa práve zapisuje. Tailwindovská utilita
       (border-l-[3px]) by tu neprešla — .ar-card nastavuje border skratkou
       a tento <style nonce="{{ csp_nonce() }}"> stojí v hlavičke až za vygenerovaným app.css. */
    .ar-org--active { border-left: 3px solid var(--ar-accent); }

    .ar-org__avatar {
        position: relative;
        display: grid;
        flex: 0 0 3rem;
        width: 3rem;
        height: 3rem;
        place-items: center;
        overflow: hidden;
        border-radius: .625rem;
        background: var(--ar-accent-soft);
        font-weight: 800;
        font-size: .9375rem;
        letter-spacing: -.02em;
        color: var(--ar-accent);
        text-transform: uppercase;
    }
    /* Obrázok leží nad iniciálami — keď sa nenačíta, ostane pod ním čitateľná
       skratka namiesto prázdneho rámčeka. */
    .ar-org__avatar img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    /* Zaradenie kanála a deň aktualizácie — drobné, nekričia na titulok. */
    .ar-chip {
        display: inline-flex;
        align-items: center;
        gap: .3rem;
        border: 1px solid var(--ar-line);
        border-radius: 9999px;
        padding: .1rem .5rem;
        font-size: .6875rem;
        font-weight: 500;
        color: var(--ar-ink-soft);
        white-space: nowrap;
    }
    .ar-chip i { font-size: .625rem; color: #6b7280; }
    .ar-chip--muted { border-style: dashed; color: #6b7280; }

    /* Prázdny výpis — po zapnutí filtra sa inak stránka javí ako rozbitá. */
    .ar-empty {
        border: 1px dashed var(--ar-line);
        border-radius: .75rem;
        background: #fff;
        padding: 3rem 1.5rem;
        text-align: center;
        color: var(--ar-ink-soft);
    }
    /* Formulár nového kanála skladá Vue komponent na triedach .btn a
       .form-control z app.css — teda na modrej pôvodného vzhľadu. Prepisuje sa
       len tu, aby administrácia ostala nedotknutá. */
    .ar-dash__new .btn {
        border-radius: 9999px;
        border-width: 1px;
        padding: .45rem 1rem;
        font-size: .8125rem;
        font-weight: 600;
    }
    .ar-dash__new .btn-primary {
        background: var(--ar-accent);
        border-color: transparent;
        color: #fff;
    }
    .ar-dash__new .btn-primary:hover { background: #9f1717; }
    .ar-dash__new .btn-default {
        background: #fff;
        border-color: var(--ar-line);
        color: var(--ar-ink-soft);
    }
    .ar-dash__new .btn-default:hover { border-color: var(--ar-accent); color: var(--ar-accent); }

    .ar-dash__new .form-control {
        border-width: 1px;
        border-color: var(--ar-line);
        border-radius: .5rem;
        font-size: .9375rem;
    }
    .ar-dash__new .form-control:focus {
        border-color: var(--ar-accent);
        box-shadow: 0 0 0 3px rgba(var(--ar-accent-rgb), .12);
        outline: none;
    }
    .ar-dash__new label {
        display: block;
        margin-bottom: .25rem;
        font-size: .8125rem;
        font-weight: 600;
        color: var(--ar-ink);
    }
    /* Zoznam obcí pod poľom mesta — bez tlmenia prekrikuje samotný formulár. */
    .ar-dash__new .form-group .border-2.border-gray-500 {
        border-width: 1px;
        border-color: var(--ar-line);
        border-radius: .5rem;
        margin-top: .35rem;
        max-height: 11rem;
        overflow-y: auto;
        font-size: .875rem;
    }
    /* Prázdny zoznam nesmie visieť pod poľom ako prázdny rámik. */
    .ar-dash__new .form-group .border-2.border-gray-500:empty { display: none; }
    /* Vue komponent má koreň .w-128, čo v Tailwinde neexistuje — dá mu šírku
       podľa karty, nie podľa najdlhšieho názvu obce. */
    .ar-dash__new .w-128 { width: 100%; max-width: 34rem; }

    /* Kým je formulár zabalený, je na stránke len tlačidlo — prázdna karta by
       zaberala pás cez celú šírku. Podklad sa nasadí až s otvoreným formulárom.
       Prehliadač bez :has() nechá formulár na papierovom podklade, čo je len
       menej pekné, nie rozbité. */
    .ar-dash__new:has(form) {
        border: 1px solid var(--ar-line);
        border-radius: .75rem;
        background: #fff;
        padding: 1.25rem;
    }
    .ar-dash__new:has(form) .btn-primary + .btn-default { margin-left: auto; }

    /* ---- Bočný panel --------------------------------------------------- */

    /* Panely vpravo skladajú Vue komponenty a x-cards.card, ktoré nosia
       triedy .card a .card_header z app.css — teda modrú hlavičku pôvodného
       vzhľadu. Prepíšeme ich len v rámci .ar-aside, aby administrácia
       a ostatné stránky ostali nedotknuté. */
    .ar-aside .card {
        margin-bottom: 1rem;
        overflow: hidden;
        border: 1px solid var(--ar-line);
        border-radius: .5rem;
        background: #fff;
    }
    .ar-aside .card:last-child { margin-bottom: 0; }

    .ar-aside .card_header {
        padding: .7rem 1rem;
        border-radius: 0;
        border-bottom: 1px solid var(--ar-line);
        background: #fff;
        font-size: .75rem;
        font-weight: 700;
        letter-spacing: .08em;
        text-transform: uppercase;
        color: #6b7280;
    }
    .ar-aside .card_header h2,
    .ar-aside .card_header h4 { margin: 0; font: inherit; letter-spacing: inherit; }
    /* Ikony hlavičiek v jednom tlmenom tóne — každý panel mal inú farbu
       a akcent tak stratil zmysel. !important prebije farby, ktoré nesú
       samotné ikony (napr. oznamy podľa tónu). */
    .ar-aside .card_header svg,
    .ar-aside .card_header i { color: #9ca3af !important; }

    .ar-aside .card_body { padding: .85rem 1rem; }
    .ar-aside .card > ul { padding: .5rem; }
    .ar-aside .card > ul > li,
    .ar-aside .card > ul > a > li { border-radius: .375rem; }
</style>
