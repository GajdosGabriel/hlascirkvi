# Návrhy rozvoja a vylepšení – Hlas Cirkvi

Dátum: 11. 12. 2026  
Cieľ: Zvýšiť návštevnosť, pravidelnú návratnosť a počet registrovaných používateľov neziskového portálu Hlas Cirkvi, pričom maximum nápadov stavia priamo na dátach a funkciách, ktoré už v projekte fungujú.

---

## 1. Silnejšie dôvody na registráciu a pravidelný návrat

### [ ] 1. Záložka „Sledované“ (Môj výber) na titulke
- **Problém:** Prihlásený používateľ dnes získa záložky (`/ulozene`) a komentovanie bez potvrdzovania, no na titulke nemá vlastný personalizovaný prúd.
- **Návrh:** Vedľa prepínačov *Najnovšie / Odporúčané / Trend / Najsledovanejšie* pridať pre prihlásených záložku **Sledované** — videá len z kanálov a od kazateľov, ktorých si používateľ označil.
- **Napojenie na kód:** `app/Filters/PostFilters.php`, `resources/views/posts/index.blade.php`, existujúce väzby `favorites` (odbery kanálov).
- **Dopad / náročnosť:** Vysoký dopad · Nízka až stredná náročnosť.

### [ ] 2. Sledovanie osôb (kazateľov a rečníkov) + upozornenie na nové video
- **Problém:** Systém osôb (`/osoba/{slug}`) spája videá jedného kazateľa naprieč desiatkami kanálov, no dnes sa dajú odoberať iba kanály, nie osoby.
- **Návrh:** Pridať tlačidlo **„Sledovať osobu“** na stránke osoby (`resources/views/persons/show.blade.php`) a voliteľné e-mailové upozornenie (alebo zahrnutie do týždenného prehľadu), keď vyjde nové video s týmto kazateľom kdekoľvek na portáli.
- **Prečo je to unikátne:** Takúto funkciu nevie ponúknuť ani samotný YouTube, keďže kňazi a rečníci hosťujú na rôznych farských a konferenčných kanáloch.
- **Napojenie na kód:** `App\Models\Person`, `App\Models\Favorite` (polymorfná väzba), `App\Models\PendingFavorite` (fungovalo by aj pre neprihlásených cez potvrdzovací e-mail).
- **Dopad / náročnosť:** Vysoký dopad · Stredná náročnosť.

### [ ] 3. Pripomienka k plánovanému živému prenosu („Upozorni ma pred začiatkom“)
- **Problém:** Návštevník na `/online-prenosy` vidí plánované vysielania, ale do času prenosu na ne ľahko zabudne.
- **Návrh:** Ku kartám v sekcii *Plánované prenosy* pridať:
  - **„Pripomenúť 15 min pred začiatkom“** (e-mailom; pre neprihlásených rovnakým mechanizmom ako pri modlitbách/komentároch → nenásilná registrácia),
  - **„Pridať do kalendára (.ics)“** jedným klikom.
- **Napojenie na kód:** `App\Models\LiveBroadcast`, `resources/views/pages/online-prenosy.blade.php`, cron v `app/Console/Kernel.php`.
- **Dopad / náročnosť:** Stredný až vysoký dopad · Stredná náročnosť.

---

## 2. Návratnosť mimo webu (Newsletter, mobil, notifikácie)

### [ ] 4. Nedeľný / týždenný e-mailový prehľad + jednoduchý odberový box
- **Problém:** Dnes sa rozosiela len mesačný súhrn (`app/Services/Newsletter.php`), rovnaký pre všetkých, a neprihlásený návštevník nikde na webe nevidí jednoduchý formulár na prihlásenie k odberu noviniek.
- **Návrh:**
  - Zaviesť **piatkový/sobotný „Nedeľný prehľad“**: nedeľné evanjelium, 2–3 súvisiace kázne, prehľad nedeľných živých prenosov a novinky zo sledovaných kanálov/osôb.
  - Pridať nenápadný odberový box na titulku a pod liturgické čítania (stačí e-mail → potvrdzovací odkaz).
- **Napojenie na kód:** `app/Services/Newsletter.php`, `app/Http/Controllers/Public/NewsletterController.php`, `resources/views/emails/newsletter.blade.php`.
- **Dopad / náročnosť:** Vysoký dopad · Stredná náročnosť.

### [ ] 5. PWA – „Pridať na plochu mobilu“ (+ voliteľné Web Push upozornenia)
- **Problém:** V `public/` zatiaľ chýba `manifest.webmanifest`. Veľká časť návštevníkov chodí na web z mobilu (najmä ráno kvôli čítaniam a v nedeľu kvôli omšiam).
- **Návrh:** Pridať ľahkú PWA vrstvu (`manifest.webmanifest`, ikony, jednoduchý service worker), aby si ľudia mohli Hlas Cirkvi pripnúť na plochu telefónu ako aplikáciu. V druhej fáze pridať voliteľné push upozornenia na začiatok vybraného živého prenosu alebo ranné evanjelium.
- **Dopad / náročnosť:** Stredný dopad · Nízka náročnosť (základné PWA), stredná (push notifikácie).

---

## 3. Organická návštevnosť z Googlu (využitie existujúcich dát)

### [ ] 6. Tematické okruhy (štítky) priraďované cez existujúce AI
- **Problém:** Ľudia na Google nehľadajú presné názvy videí, ale témy (*„kázeň o odpustení“*, *„kresťanská prednáška o manželstve“*, *„svedectvá obrátenia“*).
- **Návrh:** Pri generovaní AI zhrnutí priradiť videu 2–3 témy z pevného, prehľadného zoznamu (napr. *Manželstvo a rodina*, *Modlitba*, *Svedectvá*, *Odpustenie*, *Mladí*, *Biblia*, *Pôst*, *Advent*, *Nádej a utrpenie*). Vytvoriť verejné tematické stránky `/tema/{slug}` a zaradiť ich do sitemapy.
- **Napojenie na kód:** `app/Console/Commands/PostSummarize.php`, `app/Http/Controllers/Public/SitemapController.php`.
- **Dopad / náročnosť:** Vysoký dlhodobý SEO dopad · Stredná náročnosť.

### [ ] 7. Verejný adresár kazateľov a rečníkov (`/osoby`)
- **Problém:** Jednotlivé profily `/osoba/{slug}` už existujú a majú JSON-LD `Person`, ale chýba im spoločný verejný prehľad/katalóg.
- **Návrh:** Vytvoriť stránku `/osoby` so zoradením podľa počtu videí a abecedy, s rýchlym filtrom mena. Zlepší to objavovanie kazateľov aj interné prelinkovanie pre vyhľadávače.
- **Napojenie na kód:** `app/Http/Controllers/Public/PersonController.php`, `routes/web.php`.
- **Dopad / náročnosť:** Stredný dopad · Nízka náročnosť.

### [ ] 8. Rozšírené vyhľadávanie (AI zhrnutia) + filter dĺžky videa
- **Problém:** `PostFilters::search()` dnes hľadá iba v `title`, názve kanála a mene osoby. Ak téma nie je priamo v titulku videa, hľadanie ju nenájde.
- **Návrh:**
  - Rozšíriť hľadanie aj na text AI zhrnutia / popisu.
  - Pridať rýchly filter dĺžky videa (napr. *Krátke do 5 min*, *Na cestu 10–30 min*, *Prednášky 30+ min*) — užitočné podľa toho, koľko času má návštevník práve k dispozícii.
- **Napojenie na kód:** `app/Filters/PostFilters.php`, `resources/views/posts/index.blade.php`.
- **Dopad / náročnosť:** Stredný dopad · Nízka náročnosť.

### [ ] 9. Prepojiť Liturgiu dňa (`/citania`) so živými prenosmi a aktuálnymi kázňami
- **Problém:** Stránka `resources/views/readings/show.blade.php` už skvelo ukazuje archívne kázne spred 3 rokov, no neprepája čitateľa s tým, čo sa deje dnes.
- **Návrh:** Doplniť na stránku čítaní:
  - blok **„Dnešné živé sväté omše“** (ak nejaké práve vysielajú alebo sú na dnes naplánované),
  - čerstvé kázne z aktuálneho týždňa k danému evanjeliu/sviatku.
- **Napojenie na kód:** `app/Http/Controllers/Public/ReadingsController.php`, `App\Services\Youtube\LiveBroadcasts`.
- **Dopad / náročnosť:** Stredný až vysoký dopad · Nízka náročnosť.

---

## 4. Vyťažiť maximum zo Živých prenosov

### [ ] 10. Živý pásik na titulke + odkaz v hlavnej navigácii
- **Problém:** Živé prenosy sú jedným z najatraktívnejších prvkov webu, no v hornom menu (`resources/views/components/navigation/main-menu.blade.php`) nemajú priamy odkaz.
- **Návrh:**
  - Pridať *Živé prenosy* do hornej navigácie (s malou červenou bodkou, keď práve niekto vysiela).
  - Keď práve beží živý prenos, zobraziť na titulke nad mriežkou kompaktný živý pásik: *„● Práve vysiela: [Kanál] – [Názov prenosu] (+ ďalšie X) →“*.
- **Napojenie na kód:** `resources/views/components/navigation/main-menu.blade.php`, `resources/views/posts/index.blade.php`.
- **Dopad / náročnosť:** Vysoký dopad · Nízka náročnosť.

### [ ] 11. Formulár „Navrhnite svoju farnosť / zbor“
- **Problém:** Mnohé farnosti a spoločenstvá vysielajú na YouTube, ale o Hlase Cirkvi nevedia.
- **Návrh:** Pridať na `/online-prenosy` aj `/osobnosti` jednoduchú výzvu *„Vysiela vaša farnosť na YouTube a chýba tu? Pošlite nám odkaz“* (napojenú na existujúcu podporu alebo jednoduchý formulár pre admina). Pridané farnosti potom prirodzene zdieľajú odkaz svojim farníkom.
- **Dopad / náročnosť:** Stredný dopad · Nízka náročnosť.

---

## 5. Komunita, zdieľanie a udržateľnosť neziskovky

### [ ] 12. Rýchle zdieľanie na WhatsApp a Messenger
- **Problém:** Kresťanské kázne, zamyslenia a modlitby sa na Slovensku najviac šíria cez WhatsApp a Messenger, no chýba na to rýchle tlačidlo.
- **Návrh:** Pri detailoch videí, modlitbách a liturgických čítaniach pridať tlačidlo **„Poslať cez WhatsApp“** a **„Kopírovať odkaz“** (s pekne pripraveným krátkym textom).
- **Dopad / náročnosť:** Stredný až vysoký dopad · Nízka náročnosť.

### [ ] 13. Sekcia „Vypočuté modlitby / Poďakovania“
- **Problém:** V databáze už existuje `fulfilled_at` a automatický mechanizmus overovania vypočutých modlitieb, ale na verejnom webe tento silný obsah nie je viditeľne vyzdvihnutý.
- **Návrh:** Na `/modlitby` pridať záložku **„Vypočuté modlitby“** (prípadne s možnosťou dopísať krátke poďakovanie). Dáva to komunite nádej, autenticitu a dôvod vracať sa.
- **Napojenie na kód:** `app/Http/Controllers/Public/PrayerController.php`, `resources/views/prayers/index.blade.php`.
- **Dopad / náročnosť:** Stredný dopad · Nízka náročnosť.

### [ ] 14. Vložiteľné widgety pre farské weby (spätné odkazy + návštevnosť)
- **Návrh:** Ponúknuť farnostiam a spoločenstvám malý vložiteľný widget (`<iframe>` / skript): *„Dnešné liturgické čítania“* alebo *„Najnovšie kázne z Hlasu Cirkvi“* s odkazom späť na `hlascirkvi.sk`.
- **Prínos:** Farnosti získajú bezplatný užitočný prvok na svoj web, Hlas Cirkvi získa kvalitné spätné odkazy (SEO) a nových čitateľov.
- **Dopad / náročnosť:** Stredný dlhodobý dopad · Nízka až stredná náročnosť.

### [ ] 15. Stránka „O projekte a podpora“
- **Problém:** V pätičke (`resources/views/layouts/footer.blade.php`) dnes chýba stránka o poslaní neziskovej organizácie a možnostiach, ako projekt podporiť.
- **Návrh:** Vytvoriť prehľadnú stránku **O projekte / Podporte nás** (poslanie, transparentné náklady na server a AI, 2 % z dane, dobrovoľný príspevok cez Pay by Square QR kód, prípadne výzva pre dobrovoľníkov).
- **Dopad / náročnosť:** Dôležité pre dôveryhodnosť a udržateľnosť · Nízka náročnosť.

---

## Odporúčané poradie (Top 4 s najlepším pomerom dopad / námaha)

Ak chceme začať tým, čo prinesie najrýchlejší a najviditeľnejší výsledok:

1. **Živé prenosy ešte viditeľnejšie (#10 + #9 + #3)**  
   Rýchle úpravy s okamžitým efektom: odkaz v hornom menu s červenou bodkou, živý pásik na titulke keď práve niekto vysiela, prepojenie na dnešné čítania (`/citania`) a následne pripomienky na plánované prenosy.
2. **Záložka „Sledované“ na titulke + sledovanie osôb (#1 + #2)**  
   Najsilnejší dôvod pre návštevníkov vytvoriť si účet a pravidelne sa vracať po vlastný výber kázní.
3. **Nedeľný e-mailový prehľad + odberový box (#4)**  
   Buduje stabilnú základňu vracajúcich sa čitateľov nezávislú od algoritmov Googlu a sociálnych sietí.
4. **Témy cez AI + verejný adresár `/osoby` (#6 + #7)**  
   Dlhodobý motor novej organickej návštevnosti z vyhľadávačov na základe obsahu, ktorý už portál automaticky zbiera.
