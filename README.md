# SZEducate - Képzésmenedzsment és Szinkronizációs Rendszer

A **SZEducate** egy professzionális, WordPress és Elementor alapú, elosztott architektúrájú (Hub-Client) bővítmény. Célja az egyetemi vagy intézményi képzések, szakok és kurzusok központosított kezelése, hálózati szinkronizálása, valamint modern, szemantikus keresőkkel és listázókkal történő megjelenítése a látogatók számára.

---

## Tartalomjegyzék

1. [Architektúra és Működési Elv](#1-architektúra-és-működési-elv)
2. [Főbb Funkciók Részletesen](#2-főbb-funkciók-részletesen)
3. [Rendszerkövetelmények](#3-rendszerkövetelmények)
4. [Telepítés és Beüzemelés](#4-telepítés-és-beüzemelés)
5. [Használati Útmutató (Szerkesztőknek)](#5-használati-útmutató-szerkesztőknek)
6. [Fejlesztői Dokumentáció](#6-fejlesztői-dokumentáció)

---

## 1. Architektúra és Működési Elv

A SZEducate rendszer nem egy hagyományos, egyedülálló bővítmény. Kétféle hálózati szerepkörben (módban) képes futni, melyet a beállításokban lehet kiválasztani:

- **Hub (Központi Adatszerver):** Ez a "karmester". Ezen a szerveren történik a képzési adatlapok logikai struktúrájának (a Sémának) a felépítése. Fogadja a kliensekről beérkező adatokat, és rendelkezik egy dedikált API végponttal a teljes rendszer napi biztonsági mentéséhez.
- **Client (Kliens Csomópont):** A publikus weboldal. Letölti és értelmezi a Hub-ról a Sémát. Itt történik a konkrét képzések (szakok) rögzítése, Excel alapú tömeges módosítása, valamint az Elementor widgeteken keresztüli megjelenítés. A Kliens a háttérben folyamatosan visszaszinkronizálja az adatokat a Hub-ra.

---

## 2. Főbb Funkciók Részletesen

### Intelligens Adatbevitel (React Editor)

A képzések rögzítése lecseréli a hagyományos WordPress felületet egy egyedi, villámgyors React alkalmazásra.

- **Dinamikus fülek:** A Séma alapján bizonyos beállítások csak akkor jelennek meg, ha relevánsak (pl. a BSc specifikus fülek eltűnnek, ha MSc képzést rögzítünk).
- **Auto-suggest címkék:** A kulcsszavak és kategóriák gépelésekor a rendszer felajánlja az adatbázisban már szereplő kifejezéseket, ezzel drasztikusan csökkentve az elgépelések (pl. _Agrár_ vs. _agrar_) számát.
- **Szigorú validáció:** A rendszer nem enged hiányos adatlapot menteni, és figyeli a kötelezően kitöltendő (piros csillagos) mezőket.

### Szemantikus AJAX Okos Kereső

Egy modern Elementor widget, amely oldalújratöltés nélkül, gépelés közben keres.

- **Súlyozott algoritmus:** A rendszer pontozza a találatokat. (Pl. 100 pont, ha a cím pontosan megegyezik, 50 pont, ha a képzési terület egyezik, és csak 5 pont, ha a szó egy hosszú leírás közepén van elrejtve). Így mindig a legrelevánsabb találat van legfelül.
- **Kategória felismerés:** Ha a keresőszó egyezik egy Telephely vagy Képzési Forma nevével (pl. _"Győr"_), a rendszer kiemelt mappaként (kategóriaként) felajánlja azt, és egyenesen a szűrt listázó oldalra irányítja a látogatót.

### Dinamikus Szaklista és Szűrés

Egy komplex listázó widget, amely képes URL paraméterek vagy tiszta SEO linkek (pl. `/kepzeseink/telephely/gyor/`) alapján automatikusan leszűrni a megjelenített képzéseket. Tartalmaz beépített Drag & Drop manuális sorrendezési lehetőséget, így a kategóriák vizuális sorrendje szabadon testreszabható.

### Tömeges Excel (XLSX) Import / Export

A WordPress admin felületébe integrált, professzionális tömeges adatkezelő eszköz.

- **Okos Sablonok:** A rendszer a Sémából generál színkódolt (a kötelező mezőket pirossal jelölő) Excel táblázatot.
- **Beépített Validáció:** A legördülő (egyválasztós) mezők az Excelben is natív legördülő listaként jelennek meg, megakadályozva a hibás adatbevitelt.
- **"Puska" munkalap:** A letöltött Excel fájl tartalmaz egy külön lapot az eddig használt összes kulcsszóval, megkönnyítve az adatrögzítők munkáját.

### Automatikus Frissítés (PUC)

A bővítmény a Plugin Update Checker (PUC) segítségével közvetlenül a GitHubról frissül. A WordPress Vezérlőpultján ugyanúgy jelzi az új verziókat, és egy kattintással frissíthető, mint a hivatalos tárolóból letöltött pluginok.

---

## 3. Rendszerkövetelmények

- **PHP:** 7.4 vagy újabb (Erősen ajánlott a PHP 8.0+)
- **WordPress:** 6.0 vagy újabb verzió
- **Elementor:** Ingyenes verzió is elegendő a widgetek használatához
- _(Fejlesztőknek: Node.js és Composer a forráskód fordításához)_

---

## 4. Telepítés és Beüzemelés

A bővítmény telepítése a standard WordPress módszerrel történik. **Ne a forráskódot töltsd le**, hanem a kiadásra kész ZIP fájlt!

### Telepítés lépései:

1.  Keresd meg a GitHub repó **Releases** (Kiadások) menüpontját, és töltsd le a legfrissebb `.zip` telepítőfájlt. _(Ez a fájl már tartalmazza a lefordított React kódokat és a szükséges PHP könyvtárakat)._
2.  Lépj be a WordPress adminisztrációs felületére.
3.  Navigálj a **Bővítmények -> Új hozzáadása** menüpontba.
4.  Kattints a **Bővítmény feltöltése** gombra az oldal tetején.
5.  Válaszd ki a letöltött `.zip` fájlt, majd kattints a **Telepítés most** gombra.
6.  A sikeres telepítés után kattints a **Bővítmény bekapcsolása** gombra.

### A Kliens beállítása és szinkronizációja:

1.  Navigálj a **Beállítások -> SZEducate Architektúra** menüpontba.
2.  Válaszd ki a **Kliens** módot.
3.  Add meg a központi **Hub URL-jét** (pl. `https://hub.sze.hu`) és a titkos **API Tokent**.
4.  Kattints a _Beállítások Mentése_ gombra.
5.  Ezután kattints a megjelenő kék színű **Séma Letöltése a Hub-ról** gombra. Ezzel a kliens megtanulja az adatlapok struktúráját.
6.  **Kritikus lépés:** Navigálj a _Beállítások -> Közvetlen hivatkozások_ (Permalinks) menübe, és kattints a **Módosítások mentése** gombra (anélkül, hogy bármit átállítanál). Ez aktiválja a SEO barát URL-eket a keresőhöz.

---

## 5. Használati Útmutató (Szerkesztőknek)

### Új képzés felvitele

1. A bal oldali menüben válaszd a **Képzések -> Új Képzés** lehetőséget.
2. Töltsd ki a Képzés Címét (ez a szak hivatalos megnevezése).
3. Válaszd ki a _Képzési Formát_. Ennek hatására a felület alján betöltődnek a szakhoz tartozó specifikus adatlap-fülek.
4. A kulcsszavak megadásánál kezdj el gépelni, és a rendszer felajánlja a korábbiakat. Több elem kiválasztásához használj Entet.
5. Kattints a **Véglegesítés és Mentés** gombra.

### Tömeges módosítás (Excel)

1. Menj a **Képzések -> Excel Import / Export** menüpontba.
2. Az _Üres Sablon Generálása_ vagy az _Adatok Exportálása_ dobozban válaszd ki a kívánt képzési formákat.
3. Töltsd le az Excel fájlt. A piros hátterű oszlopok kitöltése kötelező!
4. Módosítsd az adatokat (a legördülő listák segíteni fognak).
5. Töltsd fel a fájlt a képernyő alján lévő importálóval. A rendszer automatikusan frissíti a meglevőket, létrehozza az újakat, és felszinkronizálja a változásokat a Hub-ra.

### Elementor Widgetek

Az oldalak szerkesztésekor az Elementor panelen a _SZEducate_ kategóriában találod a widgeteket:

- **SZEducate Okos Kereső:** Bárhova elhelyezhető. Beállítható benne, hogy "Enter" ütése esetén melyik URL-re vigye a látogatót (Céloldal). A **„Szűrés (aloldalakhoz)"** szekcióban egy vagy több séma-mezőre (pl. Képzési Forma = BSc) korlátozható, hogy egy szűrt aloldalon csak az oda illő képzésekben keressen.
- **SZEducate Szaklista:** A fő archívum widget. Megadhatod benne az alapértelmezett csoportosítást (pl. Képzési Terület szerint), és egyedi sorrendet is felállíthatsz. Automatikusan reagál, ha a Keresőből vagy a Kulcsszavak widgetből érkezik a látogató. A **Dinamikus Szűrők** közül beállított alap szűrő (pl. csak MSc) mindig érvényes, de nem jelenik meg badge-ként; ha a látogató keresésből érkezik, a badge mellett egy „Szűrő törlése" link visszavezet a teljes (alap-szűrt) listára. A **Látogatói szűrők (panel)** szekcióban a beégetett szűrők (Munkarend, Nyelv, Duális, Emelt érettségi) mellé tetszőleges további séma-mező (**Extra szűrők a sémából**) és egy kliensoldali **kereső mező** is felvehető.
- **SZEducate Képzéskártyák:** A Szaklista kártyás (3–4 oszlopos rács) változata, külön widgetként. Kártyánként kiemelt kép (ennek hiányában a Beállítások oldali alapértelmezett kép), választható séma-mezőkből címkék (pl. képzési forma, tudományterület), opcionális „Felirat: érték" adatsorok és „Tovább" gomb; a kártya egésze kattintható. A kártya sarkában állapot-pötty jelzi a meghirdetést: aktív képzésnél pulzáló, a színe a Stílus fülön állítható, nem meghirdetettnél szürke (kikapcsolható). Opcionális csoportosítás fejléccel, alap szűrők és láthatóság-kapcsoló ugyanúgy, mint a Szaklistában; a **Látogatói szűrők (panel)** szekcióban a látogatónak szóló szűrőpanel (Munkarend / Nyelv / Duális / Emelt érettségi, kereső mező és tetszőleges további séma-mezők) is bekapcsolható. Működik a Szaklista keresőjével és kategórialinkjeivel is: a `?sz_search=` szabadszavas keresést, a `/oldal/<mező>/<érték>/` kategória-URL-t és a `?sz_group=` csoportosítást ugyanúgy kezeli, mint a Szaklista, így a `/képzések/` összes-szak oldalon a régi widget helyére tehető. Ár, előjelentkezés és leírás egyelőre nincs a kártyán.
- **SZEducate Kulcsszavak:** Kiteszi egy adott szak címkéit. Ha megadod a "Szaklista" oldalad URL-jét a beállításaiban, a címkék kattinthatóvá válnak.
- **SZEducate Ismétlődő Lista (Repeater):** Egy Séma Tervezőben „Táblázatos Ismétlődő" típusú mező sorait jeleníti meg. Elrendezések: **Táblázat** (alapértelmezett), **Kártyák (címke + érték)** és **Kártyák (szerepekkel)**. Az utóbbiban a szerkesztő a repeater almezőit szerepekhez rendeli (Kép, Cím, Alcím, Szöveg, Link URL, Gomb felirat, Videó URL; a gombnak fix felirat is adható), az üres sorok és szerepek nem jelennek meg. A kimenet stabil BEM-osztályokat használ (`szeducate-cards`, `szeducate-card`, `szeducate-card__img`, `__title`, `__subtitle`, `__text`, `__btn`, `__play`), a CSS 0 specificitású (`:where()`), így a téma / sablon globális osztályai felülírják. Videó URL esetén lejátszás-gomb nyílik (YouTube / Vimeo / közvetlen videófájl, a „Képzés Videó" widget logikájával, csak kattintásra tölt be). **Rács** vagy **lapozós carousel** mód (opcionális automatikus léptetés: 3 mp után indul, 2 mp-enként lép; egérrel fölé állva megáll; `prefers-reduced-motion` esetén nem mozog; Előző / Következő gomb).
- **Repeater `image` almező (Kép (Médiatár)):** A Séma Tervezőben a repeater almezői közé felvehető `image` típus. A Kliens szerkesztőben Médiatár-választó, a tárolt érték a kép **URL-je** (nem attachment ID, ugyanúgy mint a legfelső szintű Kép mezőnél), a Repeater widget `<img loading="lazy">`-ként írja ki (az alt a sor első szöveges almezője). Az Excel export / import a repeater JSON-jában URL-szövegként viszi.
- **Kapcsolódó hírek:** A bejegyzések (post) szerkesztőjében a „Kapcsolódó képzések" meta boxban (kereshető lista) több képzés (`sz_course`) kijelölhető; a kapcsolat ismételhető post meta (`_szeducate_related_course`). A képzés Single sablonjában egy Elementor **Loop Grid** „Query ID" mezőjébe `szeducate_related_news` írva az aktuális képzéshez rendelt hírek jelennek meg (Polylang esetén a képzés fordításaira is kiterjed, a nyelvi szűrést a hírlista végzi). A „Híreink" szekció eltüntetéséhez a **SZEducate Láthatóság** „Vizsgált mezők" listájában a **Kapcsolódó hírek száma [`_related_news`]** virtuális mező választható („A mező ÜRES" → elrejt).

---

## 6. Fejlesztői Dokumentáció

### Kódstruktúra

A bővítmény modern, szeparált architektúrára épül:

- `szeducate.php`: A fő belépési pont és a PUC frissítő inicializálása.
- `src/index.js`: A React (Gutenberg) alapú szerkesztőfelület teljes forráskódja.
- `includes/class-szeducate-client.php`: A Kliens háttérlogikája, API végpontok (AJAX Kereső) regisztrálása.
- `includes/class-szeducate-import-export.php`: A PhpSpreadsheet alapú, formázott XLSX generátor és importáló.
- `includes/widgets/`: Az Elementor widgetek objektumorientált osztályai.

### Fordítás és Csomagolás (Build folyamat)

Ha módosítod a React forráskódot (`src/index.js`) vagy frissíted a PHP könyvtárakat, új _Release_ fájlt kell generálnod.

1.  **React kód lefordítása:** A bővítmény mappájában futtasd a `npm run build` parancsot. Ez generálja le a minifikált fájlokat a `build/` mappába.
2.  **PHP könyvtárak letöltése:** Futtasd a `composer install` parancsot, ami létrehozza a `vendor/` mappát (benne a PhpSpreadsheet-tel).
3.  **Csomagolás:** Jelöld ki a fájlokat, és csomagold `.zip` formátumba. **Fontos:** A `node_modules` és a `src` mappákat _ne_ tedd bele a terjesztésre szánt ZIP fájlba, de a `vendor` és `build` mappák kötelezően legyenek benne!

### Verziókövetés és Automatikus Frissítés kiadása

Az élő weboldalak (Kliensek) a Plugin Update Checker segítségével figyelik a GitHub tárolót. Új frissítés kiadásához:

1.  Módosítsd a verziószámot a `szeducate.php` fejlécében (pl. `Version: 1.0.2`-re).
2.  Készíts egy commitot a frissített fájlokkal a `main` (vagy `master`) branch-re.
3.  Hozz létre egy új **Release**-t a GitHubon, és csatold hozzá az előző pontban elkészített, mindent tartalmazó `.zip` fájlt.
4.  A weboldalak WordPress rendszere ezt érzékelni fogja, és felajánlja az adminisztrátoroknak a frissítést.

## Changelog

### 0.9.85

- **Hívható telefonlinkek, több cím / szám egy mezőben.** A „36 (96) 613-750" és „(96) 613-560" alakú számokból `tel:+36…` hivatkozás készül (eddig `+` nélküli, nem hívható szám), a perjeles mellék a tárcsázóban szünet után megy ki. Ha egy mezőben több e-mail vagy telefonszám áll, mindegyik külön linket kap; a szabad szövegből („nincs link", `*`) nem lesz `http://…` hivatkozás.
- **Logikai mező: „1" helyett „Igen".** Az Excel-importból szövegként érkező `1` / `0` érték is Igen / Nem formában jelenik meg.
- **Támogatási Táblázat mobilon és fülön belül.** Telefonon a hosszú szaknév a címke alá törik, nem vágódik le a vége; a fül jelzője nem marad elkent folt, ha a táblázat rejtett fülön töltődik be; a lapozóban látszik az aktív oldal száma, és érvényesül a „Gomb keret" szín.

### 0.9.84

- **SEO alapok a Kliens oldalon (#105).** A képzésoldalak (`sz_course`) `<meta name="description">`-t kapnak a képzés adataiból (`kepzes_rovid_bemutatasa` → `leiras` → `leiras_osszefoglalas` → `cta_szoveg`, HTML nélkül, 155 karakterre szóhatáron vágva); SEO-bővítmény (Yoast, Rank Math, SEOPress, AIOSEO) mellett nem ír semmit. Az Elementor lebegőgomb (`e-floating-buttons`) kikerül a WP-webtérképből.

### 0.9.83

- **Szerkesztő: lejárt munkamenet után nem bukik el csendben a mentés (#104).** A REST nonce mostantól frissíthető: érvénytelen nonce-nál (403 `rest_cookie_invalid_nonce`) a szerkesztő friss nonce-ot kér (`admin-ajax.php?action=rest-nonce`) és egyszer újrapróbál, a Heartbeat `rest_nonce`-át is átveszi – így a „Munkamenet lejárt" ablakból való újrabelépés után oldal-újratöltés nélkül lehet menteni (mentés, verziók, visszaállítás, szerkesztési zár). Sikertelen mentésnél egyértelmű üzenet („A mentés NEM történt meg…, ne töltsd újra az oldalt") és piros „Mentés sikertelen hh:mm" jelzés a gomb alatt.

### 0.9.82

- **Repeater `image` almező.** A Séma Tervezőben a repeater almezői közé új „Kép (Médiatár)" típus vehető fel; a Kliens szerkesztőben Médiatár-választó (a tárolt érték a kép URL-je), a Repeater widget `<img loading="lazy">`-ként írja ki.
- **Repeater widget: „Kártyák (szerepekkel)" elrendezés.** Az almezők szerepekhez rendelhetők (kép, cím, alcím, szöveg, link, gomb felirat – fix felirattal –, videó). Stabil `szeducate-card*` BEM-osztályok, 0 specificitású alap-CSS, rács vagy lapozós carousel mód (automatikus léptetés, hover-megállás, `prefers-reduced-motion`, Előző/Következő gomb), videó lejátszás-gomb. Az alapértelmezett elrendezés a Táblázat; a régi kártya felirata „Kártyák (címke + érték)".
- **Kapcsolódó hírek.** A bejegyzéseken „Kapcsolódó képzések" meta box; Loop Grid „Query ID" = `szeducate_related_news` az aktuális képzéshez rendelt híreket adja (Polylang-fordításokkal). A SZEducate Láthatóságban új virtuális mező: „Kapcsolódó hírek száma" (`_related_news`).
- **Képzés Videó widget:** az oEmbed-feloldás eredménye tranziensben gyorsítótárazva (közös segéd a kártyák lejátszójával).

### 0.9.81

- **Támogatási Táblázat: a „Képz. forma" jelölés jelvényként jelenik meg.** Az N / L / T jelölés ugyanolyan jelvény, mint a Fin. forma A / K jelvénye (azonos betűtípus, méret, belső margó, lekerekítés), így nem tér el a tipográfiája, és telefonon sem csúszik el. Új beállítások: Képz. forma jelvény szövegszíne és háttere.

### 0.9.80

- **Hub-elutasítás érthetően, pontosabb verzió-előzmény.** Ha a Hub 403-at ad egy már létező képzés mentésekor, az üzenet kimondja az okot: a feltételt a Hubon MÁR TÁROLT adatra értékeli (Hub ID-val és a feltétel-mezőkkel), ezért a helyi átállítás nem segít. A Szerkesztő „Verzió Előzmények” panelje külön szöveget ír, ha a Hub elutasította a hozzáférést, ha a képzés még nincs szinkronizálva, és ha a Hub tényleg elérhetetlen; a Hub által elutasított mentések helyi verziója „⚠ Hubra nem került fel” jelölést kap.

### 0.9.79

- **Képzéskártyák: módosítható adatsorok.** A „További adatsorok" beállítás ismétlővé vált: soronként elrejthető vagy átírható a mező címkéje, és `{value}` / `{label}` helyőrzős sablonnal módosítható a kiírt szöveg (pl. `{value} félév`). A korábban elmentett, régi beállítású kártyák változatlanul működnek, amíg az új ismétlő üres.

### 0.9.78

- **Támogatási Táblázat: jelmagyarázat levágásának javítása.** A `?` jelmagyarázat-buborékot a táblázat burkolója levágta (főleg egysoros táblázatnál). A buborék most a jelzőhöz igazodva, a burkolón kívül jelenik meg, és nem lóg ki a képernyő szélén.
- **Támogatási Táblázat: munkarend-fül elrejtése a „Képz. forma" oszlopnál.** Bekapcsolt „Képz. forma oszlop" beállításnál és egyetlen munkarendnél a (feleslegessé váló) munkarend-fül nem jelenik meg. Több munkarendnél a fülek maradnak.

### 0.9.77

- **Támogatási Táblázat: „Képz. forma" oszlop egyetlen munkarendnél.** A widget Feliratok szekciójában új, alapból kikapcsolt kapcsoló: bekapcsolva, ha a képzésnek csak egy munkarendje van, a Fin. forma oszlop elé új „Képz. forma" oszlop kerül (N – Nappali, L – Levelező, T – Távoktatás) jelmagyarázattal. A munkarend → jelölés párok, az oszlop felirata és szélessége állítható; több munkarendnél az oszlop nem jelenik meg. A meglévő oldalak nem érintettek.

### 0.9.76

- **Új dinamikus tag: „Képzés Címe – tördelhető (SZEducate)".** A képzés címét írja ki, a perjel (`/`) után láthatatlan tördelési ponttal (zero-width space). A hosszú, perjeles szaknevek (pl. „Élelmezésszervező szakmérnök/szakmenedzser") így a perjelnél törnek, nem a szó közepén, és nem lógnak ki az oszlopból. A beépített „Bejegyzés címe" tag változatlan, a meglévő oldalak nem érintettek; az új tagot a sablon címsorában kell kiválasztani.

### 0.9.75

- **„Képzés Adat" dinamikus tag: a magyar formázású dátum számmal jelenik meg (#86).** A „Magyar formázás" mostantól a dátum típusú mezőket `2027. 02. 20.` alakban írja ki (ÉÉÉÉ. HH. NN.), a korábbi `2027. február 20.` hónapnévvel írt forma helyett. A tárolt érték változatlanul `ÉÉÉÉ-HH-NN`.
- **Figyelem:** a „Magyar formázás" módot használó meglévő oldalakon a dátumok a frissítés után az új, számos alakban jelennek meg. A „Nyers érték" mód és a szám típusú mezők formázása nem változott.

### 0.9.74

- **Excel import: a dátum mezők ÉÉÉÉ-HH-NN formátumban kerülnek be (#84).** Az importer korábban a dátumcellákat a cella megjelenített formátumában olvasta be (`toArray()`), ezért a valódi Excel-dátumok amerikai `8/31/2027` alakban kerültek a `date` típusú mezőkbe (pl. jelentkezési határidő). Mostantól a cella nyers értékéből számol, így a cella számformátumától függetlenül `2027-08-31` lesz. Szövegként beírt dátumnál az egyértelmű formátumokat (`2027.02.20.`, `20.02.2027`, `2027/02/20`, egyértelmű perjeles) alakítja át; ami nem felismerhető (pl. „2026. szeptember"), vagy nem eldönthető sorrendű (`3/4/2027`), az érintetlen marad. Nem éjféli időrész megmarad (`2027-03-15 14:30`).
- **Nem érinti:** a már tárolt adatot nem írja át; a korábban betöltött rossz formátumú dátumok javítása külön lépés.

### 0.9.73

- **Indulás időszaka: szavanként szétesett régi értékek visszaállítása (#82).** Egyes képzéseknél a többszavas opció szavanként szétesve volt tárolva (pl. `Szeptemberi; általános; eljárás` a `Szeptemberi általános eljárás` helyett), ezért a szerkesztőben egyik opció sem látszott bejelölve, a 0.9.72 óta pedig „(egyéb)" elemként jelentek meg. A Kliens és a Hub szerkesztője betöltéskor visszaállítja az opciót, ha az egymás utáni elemek pontosan egy többszavas séma-opció szavai; a vesszővel összefűzött maradékot is kezeli, a duplikációt kiszűri. Ami nem illeszkedik, érintetlen marad. Minden jelölőnégyzet-mezőre érvényes.
- **Nem érinti:** a Hubon már tárolt adatot nem írja át tömegesen; a javított érték a képzés következő mentésekor kerül vissza az adatba.

### 0.9.72

- **Indulás időszaka: szabad szöveges „Egyéb időszak" (#80).** Az `indulas_idoszaka` jelölőnégyzet-mező alatt szövegmező jelent meg (pl. „2027 február"), a Kliens szerkesztőben és a Hub Képzések áttekintő szerkesztőjében is. Az érték ugyanabba a listába kerül, mint a bejelölt séma-opciók, így az import/export, a státusz widget és a szűrők változtatás nélkül kezelik. A séma-opciókon kívüli értékek „(egyéb)" felirattal, bejelölve jelennek meg, és a pipa kivételével törölhetők. A `;` karaktert (ez az elválasztó) szóközre cseréli, a duplikációt kis/nagybetűtől függetlenül kiszűri.
- **Csak ennél a mezőnél:** a többi jelölőnégyzet-mező értékkészlete zárt marad (`CUSTOM_VALUE_CHECKBOX_KEYS`, a két szerkesztőben egyformán tartandó). A státusz widgetben a nem ismert időszak a „Később" sor végére kerül; ha csak ilyen van megadva, az lesz a „Következő indulás".

### 0.9.71

- **WYSIWYG szerkesztő: betűtípus, betűméret és igazítás (#78).** A Kliens szerkesztő formázott szöveg (WYSIWYG) mezőjének eszköztára két sorra bomlik, és új legördülők kerülnek bele: betűtípus (Montserrat, Arial, Georgia, Times New Roman, Verdana, Courier New) és betűméret (12–32px). Az alapértelmezett a Montserrat 16px: a szerkesztő törzse ezt használja, így az alap szöveg nem kap felesleges inline stílust.
- **Igazítás: balra, középre, jobbra, sorkizárt, és új „Sorkizárt (utolsó sor középen)" gomb.** Az utolsó sor középre zárása `text-align:justify` + `text-align-last:center` stílussal készül; a többi igazítás-gomb törli a `text-align-last`-ot, hogy ne maradjon vissza. A frontenden a „Képzés Adat" dynamic tag kimenete csak erre az egy esetre engedélyezi a `text-align-last` tulajdonságot a `wp_kses_post` szűrőben (globálisan nem).
- **Nem érinti:** a Hub oldali Képzések áttekintő szerkesztőjét (sima `wp_editor`). A szerkesztő-előnézetben a Montserrat csak akkor látszik, ha a böngészőben elérhető; a frontenden a téma betűtípusa érvényes.

### 0.9.70

- **Javítás: az automata inaktiválás nem működött (#76).** A napi ellenőrzés a `passziv_ettol` mezőt olvasta, a sémában viszont az "Inaktiválás dátuma (ha van)" mező kulcsa `inaktiv_ettol`, így a megadott dátum sosem váltott ki inaktiválást - a lejárt képzések aktívak maradtak. Mostantól az `inaktiv_ettol` (és a régi `passziv_ettol`) dátumot is figyeli, és a dátum napján már inaktivál (a widgetekkel egyezően: "ma >= dátum"). Az inaktiválás után a Hub felé szinkronizál, és a listázó widgetek gyorsítótárát is üríti.
- A Képzések lista tömeges **Aktiválás** művelete is az `inaktiv_ettol` mezőbe írja a megadott lejárati dátumot (korábban egy, a sémában nem létező `passziv_ettol` kulcsba).
- **Figyelem frissítéskor:** a következő napi futáskor (legfeljebb 24 órán belül) minden, már lejárt dátumú, de még aktív képzés egyszerre inaktívvá válik és szinkronizálódik a Hubra.

### 0.9.69

- **Dinamikus hivatkozás címke: működő `mailto:` / `tel:` (#74).** Az Elementor „Előtte" mezőjébe írt `mailto:` / `tel:` mögé eddig `http://` került (`tel:http://+3630…`), mert a WordPress `esc_url()`-je a séma nélküli e-mailt / telefonszámot automatikusan `http://`-sel látta el. Mostantól az e-mail és a telefonszám felismerése után séma nélküli, tisztított érték (a telefonszámból szóköz, kötőjel, zárójel kikerül) adódik át; ha az „Előtte" üres, a címke maga teszi hozzá a `mailto:` / `tel:` előtagot. A „Képzés Adat" címke „Kattintható hivatkozásként" módjában is javítva.
- **A „Képzés Videó URL (SZEducate)" címke új neve: „Képzés Hivatkozás (SZEducate)" (#74).** Nem csak videóhoz használható: bármely Link mezőbe köthető, és mostantól az E-mail típusú séma-mezők (pl. kapcsolattartó e-mail) is kiválaszthatók benne. A belső azonosító nem változott, a meglévő oldalak nem sérülnek.
- **„Másolás ikon (vágólap)" a „Képzés Adat" címkében (#74).** Új kapcsoló: az érték mellé kattintható ikon kerül, ami a vágólapra másolja (pl. kapcsolattartó e-mail / telefonszám); sikeres másoláskor rövid ideig pipára vált. Az ikon a szöveg színét és betűméretét követi (`.szeducate-copy` CSS-osztállyal átszabható), mailto / tel hivatkozáson belül sem indítja el a levelezőt / tárcsázót, billentyűzettel is használható.

### 0.9.68

- **Képzéskártyák: a Szaklista keresője és kategória-URL-je is működik (#72).** Eddig a widget figyelmen kívül hagyta a `?sz_search=` paramétert (a Szaklista Kereső widget ide irányít) és a `/oldal/<mező>/<érték>/` kategórialinket, ezért a `/kepzesek/` összes-szak oldalon nem lehetett a régi Szaklista helyére tenni. Mostantól: a szabadszavas keresés a Szaklista pontozásával szűr és rendez (cím pontos / eleji / szó / rész egyezés, kiemelt mezők nagyobb súllyal), a kategórialink felülírja az alap szűrőket, a `?sz_group=<mező>` felülírja a csoportosítást (csak létező séma-mezőt fogad el). Új „Aktív szűrő kiírása a lista fölött" és „Szűrő-törlő link szövege" vezérlők (mint a Szaklistában): csak extra szűrésnél (kereső / kategórialink) jelenik meg, az alap szűrőt nem írja ki.
- **Mindkét listázó widget: extra látogatói szűrők a sémából (#72).** A „Látogatói szűrők (panel)" szekcióban új **Extra szűrők a sémából** ismétlődő vezérlő: bármely választó (select / radio / checkbox) vagy igen/nem (boolean) séma-mező felvehető a Munkarend / Nyelv / Duális / Emelt mellé, saját felirattal (üresen a séma címkéje). A beágyazott al-mezők (pl. Munkarend csoportok › Variánsok › Finanszírozási forma) is kiválaszthatók; az archivált és a nem szűrhető típusú (szöveg, wysiwyg, kép…) mezők nem szerepelnek a listában. Választó mezőnél jelölőnégyzetes pirulák (egy szűrőn belül VAGY, szűrők között ÉS), boolean mezőnél Igen/Nem választó.
- **Mindkét listázó widget: kereső mező a látogatói szűrőpanelben (#72).** Új „Kereső mező a panelben" kapcsoló (felirat, helyőrző szöveg állítható): gépelés közben, újratöltés nélkül szűri a listát a képzés neve és a kiválasztott mezők között (alapból képzési forma, képzési terület, kulcsszavak), kis-/nagybetű- és ékezetfüggetlenül, több szóra ÉS-kapcsolattal. A „Szűrő törlése" a keresőt is üríti. Ez a kliensoldali kereső a már betöltött listán szűr, nem azonos a szerveroldali `?sz_search=` kereséssel.
- A „Látogatói szűrőpanel" stílus-szekció mostantól mindig látszik a Szaklistában és a Képzéskártyákban is (korábban csak bekapcsolt beégetett szűrőnél), mert a panel az extra szűrők vagy a kereső mező miatt is megjelenhet.
- Közös kód: `includes/widgets/class-szeducate-filter-extras.php`. A phpstan-baseline-t is frissítettem (a 0.9.66-ban a Képzéskártyák widget bejegyzése kimaradt belőle, emiatt a `composer stan` már a `main`-en is 3 hibát jelzett).

### 0.9.67

- **Képzéskártyák: látogatói szűrők (#70).** A 0.9.66-ban bevezetett Képzéskártyák widgetből kimaradt a Szaklistában is meglévő **Látogatói szűrők (panel)**: a kártyák fölött megjelenő, újratöltés nélküli (kliensoldali) szűrőpanel Munkarend, Nyelv, Duális és Emelt szintű érettségi szűrővel. Szűrőnként külön kapcsolható és átnevezhető, a panel címe, a törlő link és a „nincs találat” szöveg állítható, a kinézet a Stílus fülön szabható. Szűréskor a nem egyező kártyák és az üres csoportok elrejtődnek; az Igen/Nem szűrők bejelölt értékére újra kattintva kivehető a jelölés. A Szaklista widget nem változott.

### 0.9.66

- **Új widget: SZEducate Képzéskártyák (#68).** A Szaklista kártyás (3–4 oszlopos) változata külön widgetként, a unichamb.sze.hu szakirányú továbbképzések oldalának mintájára: kiemelt kép (ennek hiányában a Beállítások oldali alapértelmezett kép), választható séma-mezőkből címkék (pl. képzési forma, tudományterület), opcionális „Felirat: érték” adatsorok és „Tovább” gomb. A kártya sarkában állapot-pötty jelzi a meghirdetést: aktív képzésnél pulzáló, a színe a Stílus fülön állítható; nem meghirdetettnél szürke (kikapcsolható). Opcionális csoportosítás, alap szűrők és láthatóság-kapcsoló, mint a Szaklistában. Ár, előjelentkezés és leírás egyelőre nincs a kártyán. A meglévő Szaklista widget nem változott.

### 0.9.65

- **Támogatási táblázat: euróban megadott ár (#66).** Az „Ár típusa” mezőbe felvehető `Félév (EUR)` és `Teljes (EUR)` opció (a Séma Tervezőben az „Ár típusa” opciólistájához kell hozzáadni). Ilyen típusnál a táblázat Ft helyett € jelet ír („1 200 € / Félév”), a tört összeg (pl. 1250,50) nem kerekítődik el. A többi típus (`Félév`, `Teljes`, üres) kimenete változatlanul forintban jelenik meg, a meglévő adatokhoz nem kell hozzányúlni.

### 0.9.64

- **Támogatási táblázat: egyetlen munkarendnél is látszik a (letiltott) lap fül (#64).** Ha a képzés csak egy munkarendben indul, a táblázat eddig nem rajzolta ki a fület, így a látogató nem látta, hogy az az egy munkarend micsoda (Nappali / Levelező / Távoktatás). Mostantól ilyenkor is megjelenik a fül az aktív színezésével, csak letiltva: nem lehet rákattintani, és nem vált semmit. Több munkarendnél a viselkedés (váltás, lapozó, csúszó jelző) változatlan.

### 0.9.63

- **Séma Tervező: a régi „Munkarend csoportok” egyszeri migráció eltávolítva (#62).** A Séma Tervező alján lévő „Egyszeri migráció” blokk, a hozzá tartozó értesítés és a kezelő kód (valamint az egyedül azt kiszolgáló segéd-függvények) törölve, így nincs a felületen élő adatbázist tömegesen módosító, véletlenül futtatható gomb. A már lefuttatott migráció eredménye (a képzések `munkarend_csoportok` adata) és a régi mezők a sémában változatlanok.

### 0.9.62

- **Szerkesztő: csak a jogosultsági mátrix által engedélyezett értékek választhatók (#60).** A Képzés szerkesztőjében a legördülő (select) és a rádiógombos mezők (pl. Képzési forma) csak azokat az értékeket kínálják fel, amiket a Hubtól kapott mátrix nem tilt: ha a kliens csak az Osztatlan képzésekhez fér hozzá, más típus nem választható. A más mezőkre vonatkozó szabályok nem tiltanak le értéket (a többi mező szerkesztés közben még változhat), egy már mentett, de nem engedélyezett érték letiltva, „(nem engedélyezett)” jelzéssel látszik, és új képzésnél az egyetlen engedélyezett érték előre ki van töltve. A mentés a szerveren is ellenőrzi az új vagy megváltoztatott értéket (a korábbról megmaradt érték nem akadályozza más mezők szerkesztését). A több értékes (jelölőnégyzetes) mezők nincsenek szűrve.

### 0.9.61

- **Jogosultsági mátrix: kliens-oldali szűrés és visszavonás (#58).** Eddig a mátrix csak a kiküldéskor és a beküldéskor érvényesült: ami egyszer lekerült egy kliensre, az ott maradt, és minden látogatói felület (Szaklista, kereső, Kiemelt Képzések) megmutatta. Most:
  - A kliens a Hubtól kapott feltételek szerint szűri a helyi képzéseket (Szaklista, kereső, Kiemelt Képzések); a nem engedélyezett képzés egyedi oldala 404 (a szerkesztők láthatják).
  - Új „Nem engedélyezett és elavult Képzések” szakasz a Beállításokban: a keresés kilistázza (és a Teljes Szinkronizáció után is megmutatja) a mátrix szerint tiltott, illetve a Hub engedélyezett listáján nem szereplő helyi képzéseket, a törlés külön, megerősített lépés, és CSAK a Kliensen töröl (a Hub adatát nem érinti). Üres vagy hibás Hub-válasz alapján nem töröl.
  - A Hub törlést küld a kliensnek, ha egy képzés szerkesztéskor kikerül a kliens jogköréből, illetve a mátrix szűkítésekor a már nem engedélyezett képzésekre. Érvénytelen mátrix nem menthető.
  - Közös, tesztelt feltétel-kiértékelő (`SZEducate_Conditions`, `php tests/test-conditions.php`) a korábbi három külön másolat helyett. A bizonytalan eset most TILT: sérült feltétel-JSON, ismeretlen operátor, hiányzó mezőnév, ismeretlen logikai operátor, üres `contains` cél. Az üres szabálylista továbbra is „nincs korlátozás”.

### 0.9.60

- **Képzések lista: tömeges Publikusság beállítás.** A Képzések listájának tömeges műveletei között új „Tömeges Publikussá tétel” és „Tömeges Publikusság visszavonása” elem. A kijelölt képzések `public` mezőjét állítja (az állapotot és a határidőt nem érinti), megerősítő kérdéssel, a Hubra is szinkronizálva, és törli a listázó widgetek gyorsítótárát, így a változás azonnal látszik.

### 0.9.59

- **Szaklista widget: kompakt szűrőpanel.** A modern megjelenés szűrő-pillei kisebbek lettek (kisebb belső margó, betűméret, térköz), és a szűrőcsoportok széles nézeten egy sorban maradnak; 1100 px alatt a sor tördelhet.

### 0.9.58

- **Szaklista widget: modern megjelenés.** A listázó widget új „Modern megjelenés” kapcsolót kap (Stílus > Elrendezés), alapból bekapcsolva: kártyás csoportok színátmenetes felső sávval, hover-emelés, a listaelemek hover-kiemelése, görgetésre belépő animáció (IntersectionObserver, a `prefers-reduced-motion` beállítást tiszteletben tartja) és modern szűrőpanel (pill-alakú, kiemelt kijelölésű szűrők). Bekapcsolva a kártya- és címstílus-vezérlők egy része nem hat; a régi kinézethez a kapcsolót ki kell venni.

### 0.9.57

- **„Képzés Adat” dinamikus tag: magyar formázás (opt-in).** Új „Érték formázása” beállítás: „Magyar formázás” esetén a dátum típusú mezők `2026. augusztus 31.`, a szám típusú mezők `50 000` alakban jelennek meg (az ezres tagoló nem törhető szóköz). Más típusú mezőt nem érint, az alapértelmezett „Nyers érték” pedig változatlan, így a meglévő oldalak nem módosulnak.

### 0.9.56

- **Képzési forma szerinti láthatóság az atomic (V4) elemeken.** Az atomic elemek új „Csak ezeknél a képzési formáknál látszik” mezőt kapnak a „SZEducate Láthatóság” szekcióban (több forma `|` jellel elválasztva, pl. `Mikroképzés | Előkészítő`). A feltétel ÉS-kapcsolatban működik a vizsgált mező feltételével: más képzési formánál az elem akkor is rejtett, ha a vizsgált mező ki van töltve (pl. mikroképzésnél véletlenül kitöltött szakirányú adat).

### 0.9.55

- **SZEducate Láthatóság a Harmonika (atomic accordion) paneleken.** Az atomic Harmonika egyes paneljei (e-accordion-item) is kapnak láthatóság-feltételt: ha a feltétel teljesül, a panel fejléce és tartalma együtt tűnik el.

### 0.9.54

- **SZEducate Láthatóság az atomic (V4) Elementor elemeken.** Az atomic konténerek (Div block, Flexbox, Grid) és widgetek új „SZEducate Láthatóság” szekciót kapnak: vizsgált mező, feltétel (üres / nem üres / igaz / hamis / egyenlő / nem egyenlő / tartalmazza) és vizsgált érték. A szabály-kiértékelés megegyezik a klasszikus (V3) elemek láthatóságával, az elrejtés szerver oldalon történik; a szerkesztőben minden látszik. Egy elemhez egy mező-feltétel tartozik, több érték `|` jellel elválasztva adható meg (pl. `Mikroképzés | Előkészítő`); ÉS-kapcsolathoz konténereket kell egymásba ágyazni. A klasszikus elemek láthatósága változatlan.

### 0.9.53

- **Új „SZEducate Kiemelt Képzések” Elementor widget.** Az oldal-független kiemeléshez új „Kiemelt kategória” taxonómia tartozik: a Képzések listájában egy tömeges művelettel („Kiemelt kategóriába helyezés”) sorolhatók be a képzések egy-egy kategóriába, checkbox-kijelöléssel. A Képzések menü alatt egyetlen „Kiemelt kategóriák” oldal adja a kategóriák kezelését (létrehozás/átnevezés/törlés) ÉS a kategóriánkénti egyedi sorrendet (drag & drop, automatikus mentéssel) – nem kell két külön menüpont közt váltani.
- **A widget maga Rács vagy Csúsztató (karusszel) elrendezésben**, „kép + cím” (a cím a képre írva, sötétítő átfedéssel) vagy „kép + leírás + gomb” kártyastílusban jeleníti meg a kiválasztott kategóriák publikált képzéseit – mindkét kártyastílus elérhető egy váltóval. Sorrend: A-Z / Z-A / Legfrissebb / Legrégebbi / Egyéni (a fenti drag & drop szerint). Teljes stílus-kontroll szett: oszlopszám/térköz, kártya háttér/border/árnyék/lekerekítés, hover-animáció (nagyítás/emelés/sötétítés), képarány, felirat-overlay pozíció és átfedés-szín, cím/leírás tipográfia, gomb normál/hover stílus, karusszelnél loop/autoplay/sebesség/nyilak/pöttyök.
- **Beállítások oldal: alapértelmezett kép a Kiemelt Képzések widgethez.** Ha egy képzésnek nincs saját kiemelt képe, ez a globálisan beállított kép jelenik meg helyette (a cím ilyenkor is rá van írva).

### 0.9.52

- **Okos Kereső – javítva: a beviteli mező elvesztette a fókuszt, amikor a találati lista megjelent.** Gépelés közben, ~0,4 mp múlva (a legördülő felugrásakor) a kurzor kiesett a mezőből, vissza kellett kattintani. Mostantól a widget a lista kirajzolása körül megőrzi és visszaállítja a fókuszt és a kurzorpozíciót (ha „a semmibe” veszett – ha közben szándékosan másra kattintasz, nem ránt vissza). Emellett: a találati doboz egy lépésben frissül, az elavult (közben túlgépelt) válaszokat eldobja, és ugyanarra a mezőre nem köt kétszer eseményt.

### 0.9.51

- **Okos Kereső – a mappa-javaslatok mostantól a szűrt aloldalakon is megjelennek.** Eddig, ha a keresőn be volt állítva egy „Szűrés (aloldalakhoz)” érték (pl. egy BSc-aloldalon `Képzési Forma = BSc`), a legördülő **egyetlen** mappa-javaslatot sem mutatott – így pl. a `győr` vagy a `pótfelvételi` keresésre nem lehetett a Telephelyre / Indulás időszakára ugrani. Mostantól a mappa-javaslatokat csak a „Mappa-javaslatok mutatása” kapcsoló kikapcsolása tünteti el; a szűrt aloldal csak a **már szűrt mezőre** nem ajánl mappát (az redundáns lenne), a többire igen. _(A mappa-link a saját dimenziójára szűr; a widget egyéb „Szűrés (aloldalakhoz)” szűkítése nem öröklődik a linkbe.)_

### 0.9.50

- **Okos Kereső – a „kategória-mezők” mostantól widgetből állíthatók.** Új „Kategória-mezők (mappa-forrás + pont-többlet)” vezérlő az Okos Kereső widgetben (Tartalom → Kereső Beállításai): a séma bármely mezője kijelölhető. Ezekből a mezőkből ajánl a legördülő „mappa” (ugorj a szűrt listához) találatot, és a rájuk eső egyezés ad több pontot a szaknak a rangsorban. Új kapcsoló: „Mappa-javaslatok mutatása” (ki állásban egy mappa-javaslat sem jelenik meg). Üresen hagyott mezőlistánál az alapkészlet fut.
- **Javítás: a „Képzési terület” mappa-javaslat újra működik.** A kereső motorja eddig a `kepzesi_terulet` kulcsot kereste, miközben az élő séma kulcsa `kepzesiterulet` (alsóvonás nélkül) – így erre a mezőre nem született sem mappa-javaslat, sem pont-többlet. A meglévő kereső-példányok az új vezérlő alapértéke révén automatikusan a javított készletet kapják. Ugyanez az elgépelés a Szaklista widget szabadszavas keresésének pontozásában is javítva.

### 0.9.49

- **Szaklista – helyes magyar ábécé szerinti rendezés.** Eddig az ékezetes kezdőbetűjű kategóriák és szakok a lista végére kerültek (nyers bájtsorrend). Mostantól az „á" az „a" után, a „b" előtt jön – a csoport-kártyáknál és a csoporton belüli szaklistában egyaránt. Ahol elérhető az `intl` PHP-kiterjesztés, a rendezés a `hu_HU` Collatort használja; e nélkül ékezet-hajtogatásos tartalék lép be, ami szintén a helyükön tartja az ékezetes betűket.

### 0.9.48

- **React szerkesztő – „Üres sor alá" és „Beillesztés alá" soronkénti gomb a Lista (repeater) mezőkben.** Eddig a „Duplikálás" a sor másolatát szúrta közvetlenül alá; mostantól ugyanoda beszúrható **új üres sor**, illetve a **vágólap sora/sorai** is – így két meglévő sor közé is könnyen kerülhet plusz sor, nem csak a lista végére. (A „+ Sor hozzáadása" és a „Sor beillesztése" a lista aljára továbbra is megvan.)

### 0.9.47

- **SZEducate Láthatóság – Kapcsoló (boolean) mező vizsgálata.** Két új feltétel a „Feltétel" listában: **`IGAZ (Kapcsoló be van kapcsolva)`** és **`HAMIS (Kapcsoló nincs bekapcsolva)`**, érték megadása nélkül. Ugyanez a harmonika „SZEducate: Feltételes fülek" `Elrejtés, ha a mező...` listájában is (`IGAZ` / `HAMIS`). A vizsgálat a plugin egységes boolean-konvencióját használja (üres, `0`, `false`, `hamis`, `nem`, `no`, `n` = hamis, minden más igaz), így akkor is helyesen működik, ha a Kapcsoló értéke logikai `true`/`false` (szerkesztő), `"1"`/`"0"` szöveg (CSV/Excel import), üres vagy nincs beállítva. Pl. „rejtsd el ezt a gombot, ha a `dualis` nincs bekapcsolva" → Feltétel: `HAMIS`.

### 0.9.45

- **Szaklista látogatói szűrők – az Igen/Nem szűrő kivehető rádiógomb.** A boolean szűrők (Duális képzésben elérhető, Emelt szintű érettségi) két jelölőnégyzet helyett **rádiógomb** (Igen / Nem), amelynek a bejelölt gombjára újra kattintva **törölhető a jelölés** – így három állapot lehetséges: `Igen`, `Nem`, illetve *egyik sem* (nincs szűrés erre a mezőre). A Munkarend / Nyelv szűrő továbbra is többválasztós jelölőnégyzet.

### 0.9.44

- **SZEducate Láthatóság – a feltétel több értéket is vizsgálhat (VAGY).** A „Vizsgált érték" mező mostantól többsoros: az `EGYENLŐ` / `NEM EGYENLŐ` / `TARTALMAZZA` feltétel **soronként egy** értéket vesz, VAGY-kapcsolatban. Pl. külön sorban `bsc`, `msc`, `mikrokepzes` → a blokk elrejthető, ha a mező bármelyikkel egyezik (ill. bármelyiket tartalmazza); `NEM EGYENLŐ` esetén akkor rejt, ha egyikkel sem egyezik. Ugyanez a harmonika „SZEducate: Feltételes fülek" `Érték` mezőjében is. Egyetlen sor = a korábbi viselkedés, a meglévő beállítások változatlanok. (Szeparátor a sortörés, nem a vessző.)

### 0.9.43

- **React szerkesztő – vágólapos sor/táblázat átvitel a Lista (repeater) mezőkben (pl. Intézményi pontok, Munkarend-csoportok › Variánsok).** A használat: két böngészőlapon két szak nyitva, az egyikről a másikra vágólapon (JSON-string) átvihető egy sor vagy az egész táblázat, minden értékkel.
  - Soronként: **Másolás** (a sor a vágólapra) és **Duplikálás** (a sor másolata közvetlenül alá kerül).
  - A „+ Sor hozzáadása" mellett: **Sor beillesztése** (a vágólap sorai a lista végére fűzve), **Táblázat másolása** (az összes sor), **Táblázat beillesztése** (a lista teljes cseréje – megerősítést kér, ha nem üres).
  - Más mezőből származó vágólap-tartalomnál a szerkesztő rákérdez; az ismeretlen al-mezőket eldobja, a hiányzókat üresen hagyja, így kicsit eltérő sémájú másik szak sora is beilleszthető.
  - `navigator.clipboard` + tartalék (`execCommand`, illetve kézi másolás/beillesztés prompttal – a Firefox nem engedi a vágólap olvasását weboldalnak).
- **Szaklista widget – látogatói szűrőpanel.** Új „Látogatói szűrők (panel)" tartalmi szekció: szűrőnként be-/kikapcsolható, hogy az adott widgeten megjelenjen-e.
  - Szűrők: **Munkarend** (Nappali/Levelező/Távoktatás), **Nyelv** (Magyar/Angol), **Duális képzésben elérhető** (Igen/Nem), **Emelt szintű érettségi kell** (Igen/Nem). A feliratok és az „Igen/Nem" címkék átírhatók.
  - A Munkarend/Nyelv értékét a beágyazott `munkarend_csoportok` listából olvassa (tartalék: az archivált felső szintű mezők), a Duális/Emelt a felső szintű logikai mezőkből.
  - A szűrés **kliensoldali, oldalújratöltés nélkül**: a lista minden szakot kirenderel, a JS rejti/mutatja őket, az üres csoportokat elrejti, és „nincs találat" üzenetet ad. „Szűrő törlése" gomb a panelen. Külön Stílus-szekció (háttér, keret, szöveg, jelölőnégyzet színe, lekerekítés, margó).
- **Státusz widget – szerkeszthető feliratok.** Új „Feliratok" szekció: az „Aktív" (alap: „JELENTKEZÉS NYITVA"), „Inaktív" („JELENLEG NEM INDUL") és „Lezárult" („JELENTKEZÉS LEZÁRULT") badge-szöveg, valamint a határidő-dátum utáni szó („határidő", üresen hagyva csak a dátum látszik) mostantól átírható. Üres mezőnél az eredeti alapszöveg jelenik meg, a meglévő példányok tehát változatlanok.

### 0.9.42

- Szaklista widget:
  - **Az alap (widgetben beállított) szűrő már nem jelenik meg aktív szűrő badge-ként.** Eddig egy MSc-listázó oldal a saját `Képzési Forma = MSc` szűrőjét is kiírta „Szűrés: Képzési Forma - MSc" formában – ez félrevezető volt, mert azt sugallta, hogy eltávolítható. Mostantól a badge **csak extra szűrésnél** jelenik meg: szabadszavas keresés (`?sz_search=`) vagy kategórialink. _(Viselkedésváltozás: ha eddig valahol tudatosan az alap szűrő kiírására támaszkodtál, az a felirat eltűnik.)_
  - Új **„Szűrő-törlő link szövege"** vezérlő (alap: „Szűrő törlése"). Az aktív szűrő badge mellett megjelenő link visszavezet az alap nézetre – kereséskor eltávolítja az `sz_search` paramétert (az alap szűrő, pl. MSc, megmarad), kategórialinknél a tiszta oldal-URL-re visz. Üresen hagyva nincs link. Színe a Stílus fülön állítható.
  - Így egy MSc/BSc-aloldalon a fenti kereső Enterrel rászűr, a látogató pedig egy kattintással visszaléphet a teljes (alap-szűrt) listára.

### 0.9.41

- Okos Kereső widget: új **„Szűrés (aloldalakhoz)"** tartalmi szekció. A sémában lévő minden egyválasztós / jelölőnégyzetes mezőhöz megjelenik egy legördülő (pl. „Szűrés: Képzési Forma"). Ha beállítasz egyet vagy többet, a kereső csak az azoknak megfelelő képzésekben keres – így egy BSc-aloldalra tett kereső csak a BSc-képzéseket találja meg. Több szűrő ÉS kapcsolatban van. Szűrt módban a legördülő nem ajánl fel „mappa" (kategória) találatokat, mert azok kivezetnének a szűrt nézetből. Üresen hagyva a működés változatlan; a meglévő kereső-példányok nem változnak. (A „Szűrés (aloldalakhoz)" szekció ugyanazt a séma-vezérelt logikát használja, mint a Szaklista widget dinamikus szűrői – érdemes a kereső „Archívum URL"-jét is a szűrt aloldalra állítani.)

### 0.9.40

- Hotfix a 0.9.39-hez: a „Képzés Adat" tag link-módú vezérlőiről (`Megjelenítés`, `Bevezető szöveg`, `Hivatkozás szövege`) lekerültek a hosszú leírások – a Dynamic Tag beállító-panel túl magas lett, egyes képernyőkön kilógott. A tippek mostantól rövid helyőrző-szövegben (`placeholder`) jelennek meg, nem növelik a panel magasságát. Működés változatlan.

### 0.9.39

- „Képzés Adat" Dynamic Tag: új **„Megjelenítés"** választó – _Szövegként (alap)_ vagy _Kattintható hivatkozásként_. Link-módban a mező értékét (egy URL-t, pl. a „Nyelvi követelmények" mezőét) `<a>` elemként írja ki a megadott felirattal (alap: „Kattints ide"; üresen maga az URL), opcionális **bevezető szöveggel** (pl. „Teljesítendő kimeneti nyelvi követelmény részletek: ") és **„Új lapon nyíljon"** kapcsolóval (`rel="noopener noreferrer"`). Így egy Címsor / Szövegszerkesztő widgetben is elhelyezhető egy dinamikus URL-re mutató inline hivatkozás, nem csak nyers URL-ként. Érvénytelen / üres URL esetén nincs kimenet (a tag Fallback mezője él). Meglévő tag-példányok változatlanul szövegként jelennek meg.

### 0.9.38

- Linkek widget:
  - Új **méret-vezérlők**: Szélesség (px/%/vw), Minimális szélesség, Minimális magasság – mindkét megjelenéshez. Eddig csak a belső margó volt állítható.
  - Új **„Megjelenés"** választó (Tartalom fül): **Gomb** (eddigi) vagy **Csak szöveg (link)**. „Csak szöveg" módban nincs háttér / keret / árnyék / belső margó – a linkek sima szövegként jelennek meg, saját szövegszínnel és opcionális hover-aláhúzással. A gomb-specifikus vezérlők (háttér, keret, padding, lekerekítés…) csak „Gomb" módban jelennek meg.

### 0.9.37

- Hotfix: a „SZEducate: Feltételes fülek" vezérlő-szekció mostantól **csak a klasszikus** Harmonika (`accordion`) widgetbe kerül be. A **nested** Harmonikába való beszúrása a szerkesztőben megbontotta a widget belső `items` ↔ gyerek-konténer szinkronját (fantom, üres konténerek). Nested harmonikán a fül tartalmi **konténerére** tett SZEducate Láthatóság a megoldás – a frontend fejléc-eltávolítás (0.9.36) ehhez változatlanul működik.

### 0.9.36

- Harmonika feltételes fülek (0.9.35) kiterjesztve az **újabb, „nested" Harmonika** widgetre is (a mostani Elementorban ez az alapértelmezett). A „SZEducate: Feltételes fülek" szekció generikus hookon jelenik meg mindkét változatnál. Nested harmonikán ráadásul elég a fül **tartalmi konténerére** rátenni a szokásos SZEducate Láthatóságot – ilyenkor a hozzá tartozó fül-fejléc is eltűnik (nem marad árva cím). A kimenet-szűrő a `.e-n-accordion-item` (`<details>`) elemeket is kezeli.

### 0.9.35

- Új: az **alap Elementor „Harmonika" (Accordion) widget** fülei **egyenként** SZEducate-láthatósághoz köthetők. A widget Tartalom fülén megjelenik a **„SZEducate: Feltételes fülek"** szekció – soronként megadható: `fül sorszáma` + `vizsgált mező` + `feltétel` (ÜRES / NEM ÜRES / EGYENLŐ / NEM EGYENLŐ / TARTALMAZZA). Ha a feltétel teljesül, a fül fejléce **és** tartalma is kimarad a kimenetből (szerver oldalon, csak `sz_course` oldalon). A rejtés a rendezett fülsorrend szerinti pozíción alapul.
- Belső: a láthatóság-feltétel kiértékelése közös helyre került (`sz_rule_matches()`); a strukturált mezők üresség-vizsgálata (0.9.24) itt is érvényes.

### 0.9.34

- „Képzés Adat" Dynamic Tag: az **„Elválasztó (több elem esetén)"** vezérlő mostantól a jelölőnégyzet (több opciós) mezőkre akkor is hat, ha az érték `;`-vel elválasztott szövegként van tárolva (eddig ilyenkor nyersen, a tárolt `;`-kkel íródott ki, pl. `Győr; Budapest; …`). Az elemek külön-külön escape-elődnek; `\n` elválasztóval minden elem külön sorba (`<br>`) kerül.

### 0.9.33

- Státusz widget – elrendezés újragondolva. A markup mostantól fix szerkezetű: a wrapper mindig függőleges (oszlop), fent a badge-ek sora, alul a „Később" sor. Így:
  - a **„Vízszintes igazítás"** a badge-eket ÉS a „Később" sort is igazítja (eddig a kiegészítő szöveg mindig balra maradt);
  - a **„Függőleges igazítás"** és a **„Vízszintes igazítás"** iránytól függetlenül ugyanazt jelenti (nem cserélik a jelentésüket a régi row/column kapcsoló miatt);
  - a badge-ek nem nyúlnak/torzulnak, előreláthatóan stackelnek;
  - a régi „Irány" → **„A badge-ek elrendezése"** (csak a két badge-re hat), új **„Térköz a 'Később' sor előtt"** vezérlő. A „Függőleges igazítás" csak akkor jelenik meg, ha a magasság-kitöltés be van kapcsolva.

### 0.9.32

- Státusz widget: új **Függőleges igazítás** vezérlő (Fent / Középen / Lent / Nyújtott – `align-items` + `align-content`) és **„Töltse ki a rendelkezésre álló magasságot"** kapcsoló. Így egy magasabb konténerben (pl. hero kép fölött) a badge-blokk függőlegesen is pozicionálható. A meglévő „Igazítás" átnevezve „Vízszintes igazítás"-ra.

### 0.9.31

- Új **SZEducate Képzés Videó** widget: egy „Link" típusú séma-mezőben (alapból `video`) tárolt hivatkozást beágyazott lejátszóként jeleníti meg. YouTube / Vimeo / stb. a WordPress beépített oEmbed-en át (nincs API-kulcs), közvetlen `.mp4`/`.webm` fájl natív `<video>`-ként, minden más nyers hivatkozásként. Vezérlők: képarány (16:9 / 4:3 / 21:9 / 1:1 / 9:16), max. szélesség, igazítás, lekerekítés, árnyék; a lejátszó reszponzívan kitölti az arány-dobozt. Ingyenes Elementorral is működik.
- Új **Képzés Videó URL (SZEducate)** URL-kategóriás Dynamic Tag (Elementor PRO): az Elementor beépített Videó widgetjének „Link" mezőjébe dinamikus forrásként beköthető, így a natív widget teljes felszerelése (előnézeti kép, lightbox stb.) használható.

### 0.9.30

- Okos Kereső widget – teljes stílus-átdolgozás. Eddig szinte minden a JS által generált HTML-be volt inline-olva, ezért az Elementor Stílus-vezérlők nem hatottak. Mostantól:
  - **Helyőrző szöveg** színe és tipográfiája állítható (`::placeholder`).
  - **Legördülő találati lista**: konténer háttér / keret / lekerekítés / árnyék / max. magasság; találati elem tipográfia, szín, hover-háttér, hover-szövegszín, belső margó, elválasztó vonal.
  - **Pöttyök**: méret, térköz, lekerekítés, szín (aktív / inaktív) – vagy teljesen kikapcsolhatók.
  - **Aktív / inaktív megkülönböztetés** kapcsoló – kikapcsolva minden találat egyformán jelenik meg.
  - Kategória-találat és a „Nincs találat" / „Összes találat" sorok színei is állíthatók.
  - Mellékesen javítva: a beviteli mező háttere / tipográfiája (font-méret) korábban az inline stílus miatt nem volt felülírható.

### 0.9.29

- Szaklista widget: a listaelemek **Hover** stílusa mostantól az **inaktív** szakokra is érvényes (eddig csak az aktívakra vonatkozott, mert a hover-szelektor a `.sz-course-active:hover`-t célozta – most a közös `.sz-course-link:hover`-t).

### 0.9.28

- Státusz widget: a meghirdetési időszakok (szeptemberi általános / pótfelvételi / februári keresztféléves) újragondolt megjelenítése. A widget a mai dátum alapján kiemeli a **soron következő indulást**, a többit halványan alálistázza („Később: …"). Új „Meghirdetési időszakok" szekció: időszakonként rövid címke + tájékoztató jelentkezési határidő (hónap/nap) a sorrendhez, előre kitöltött alapértékekkel. Ki is kapcsolható (akkor egyszerű felsorolás).

### 0.9.27

- Repeater widget: **Oszloponkénti igazítás** Stílus-szekció – a kiválasztott Repeater mező minden oszlopához külön állítható a szöveg vízszintes (balra/középre/jobbra) és függőleges (felülre/középre/alulra) igazítása, reszponzívan is. Az összevont (rowspan) cellák igazítása inline `!important`-tal középre-középre kényszerítve marad.

### 0.9.26

- Repeater widget: az összevont (több sort átfogó) celláknál a tartalom vízszintesen és függőlegesen is középre igazodik; a többi cella marad felül.

### 0.9.25

Hotfix a 0.9.24-hez

- Támogatási Táblázat: a sorok a frontenden mostantól automatikusan rendeződnek – szak / szakosodás ABC-sorrend (magyar ábécé, ékezet-független), azon belül a magyar nyelvű változat előre, majd a séma szerinti nyelvsorrend, legbelül az állami finanszírozás az önköltséges előtt. A Kliens szerkesztő a Munkarend csoportok mezőnél tájékoztat erről.
- A „Link beszúrása" gombról lekerült az emoji.

### 0.9.24

Megbeszélés 2026-09-02 – támogatási táblázat, intézményi pontok, indulás időszaka

- **Séma Tervező:** repeater al-mezőkhöz új „Hosszúszöveg" és „Hosszúszöveg (linkelhető)" (`richtext`) típus. A `richtext` a Kliens szerkesztőben szövegközi hiperhivatkozást enged, a frontenden `wp_kses` szűri.
- **Támogatási Táblázat widget:**
  - Szakosodás: új „Beágyazott al-mező: Szakosodás" (alap: `szakosodas`). Ha a variáns-soron ki van töltve, a név `Szak neve - Szakosodás (nyelv nyelven)` formában jelenik meg.
  - Lapozás munkarend-fülönként: állítható küszöb (alap 8), fölötte `oldalak = ⌈n/küszöb⌉`, a sorok kiegyenlítve. Jobb alsó sarokban szám-gombok + nyilak, saját „Lapozó" Stílus-szekcióval.
  - Jelmagyarázat: bekarikázott „?" a Fin. forma fejlécben, hover/fókusz buborékkal (A = …, K = …), ki-be kapcsolható, állítható szöveggel.
  - A finanszírozási forma / ár típusa al-mező alapértelmezett kulcsa a valós sémához igazítva (`finanszirozasi-forma`, `ar-tipusa`).
- **Repeater widget:** `richtext` (wp_kses) és `textarea` (nl2br) cellák; új „Azonos cellák függőleges egyesítése" kapcsoló (oszloponként, `rowspan`).
- **React szerkesztő:** repeater rekord/kártya nézetre vált sok oszlopnál vagy hosszúszöveg-oszlopnál; a `richtext` cella textarea + „Link beszúrása" gombbal és élő előnézettel.
- **Láthatóság szűrő:** a strukturált (repeater/links) mezők „üres/nem üres" vizsgálata JSON-alapú – nincs több „Array to string" warning.

### 0.9.23

- Disable duplicate course button

### 0.9.22

- Urgent fix for course duping on server callback for hub ID

### 0.9.21

- Hot fix widget design

### 0.9.20

- Added new widget to solve problem of different "munkarendek"

### 0.9.19

- Fixed boolean error on frontend

### 0.9.18

feat: Widget audit - fix broken Style controls, add caching, new Repeater widget

- Fixed several Elementor Style controls that silently did nothing because the widgets baked the same CSS properties into inline `style` attributes (which always win over stylesheet rules): Státusz widget typography section, Szaklista widget category-title border/typography and item typography, Linkek widget button typography.
- Added a per-request course-data cache (`SZEducate_Client::get_course_data_for_post()`) and wired it into the Linkek/Státusz/Kulcsszavak widgets, the Dynamic Tag, and the visibility ("hide if empty") filter - a single course page could previously fire the same `course_data` query 4-6+ times per load.
- Fixed the "Képzés Adat" Dynamic Tag producing literal "Array, Array" output when a repeater/links-type field was selected.
- Added `rel="noopener noreferrer"` to the Linkek widget's `target="_blank"` links.
- Added a new **SZEducate Ismétlődő Lista (Repeater)** widget to display repeater-type schema fields (table or card layout, fully styleable).
- Added a new **Képzés Kép** Image Data Dynamic Tag so image-type schema fields can be used as the source for Elementor's native Image widget.

### 0.9.17

- Fixing the realtime editing lock on cross-client mode.

### 0.9.16

feat: Implement custom table plugin for TinyMCE editor

- Added a custom table plugin `szeducate_table` to the TinyMCE editor, providing functionalities for table creation, row/column manipulation, cell merging, and properties editing.
- Enhanced user experience with drag-selection for multiple cells and visual feedback for selected cells.
- Integrated the new table plugin into the editor's toolbar and ensured compatibility with existing features.
- Updated the plugin version to 0.9.16 in the main plugin file.

### 0.9.15

- Refactor code structure for improved readability and maintainability

### 0.9.13

Enhance SZEducate plugin functionality and performance

- Added 'enabled' column to clients table to manage client activation status.
- Updated client queries to filter out disabled clients.
- Introduced AJAX endpoints for pinging clients and hub for connection testing.
- Implemented size limit checks for course data to prevent oversized payloads.
- Enhanced admin interface for managing clients, including token regeneration and status toggling.
- Added uninstall script to clean up plugin data based on admin settings.
- Improved user permissions by allowing Editors to manage courses.
- Added localization support for plugin strings.

### 0.9.12

Enhance database schema and caching mechanisms

- Added `owner_client_id` column to the `szeducate_courses_data` table and updated related indexes.
- Implemented caching for table columns to reduce database queries during course operations.
- Refactored backup manager to utilize cached column data and improved client data retrieval with API token authentication.
- Updated client API to verify webhook signatures using existing API tokens for enhanced security.
- Introduced parallel request handling for client notifications to improve performance during sync operations.
- Added methods for caching course data and invalidating the cache upon updates or deletions.
- Improved error handling and logging for webhook dispatches and client notifications.
- Ensured database migrations run automatically on plugin version changes to maintain schema consistency.

### 0.9.11

-Add new features for course synchronization and management, including full resync and orphaned course cleanup

### 0.9.10

- Enhance SZEducate Client API with batch sync and dynamic column handling
- Added a new endpoint for batch course synchronization in SZEducate_Client_API.
- Implemented flatten_dynamic_columns method to handle dynamic fields in course data.
- Updated webhook_sync_course_batch method to process multiple courses and deletions in a single request.
- Improved delete_local_course_by_hub_id method for better handling of course deletions.
- Introduced SZEducate_Sync_Log class for logging sync operations and errors.
- Enhanced the Hub API to dispatch webhooks for course creation and deletion asynchronously via WP-Cron.
- Updated client-side JavaScript to dynamically build input controls based on field types.
- Fixed input placeholder for options to use semicolons for separation.
- Included sync log functionality for better tracking of sync operations.

### 0.9.9

- Localization fixage

### 0.9.8

- HUB fix

### 0.9.7

- RBAC

### 0.9.6

- Version control and localization

### 0.9.5

- Backup Automation + editing fixup

### 0.9.4

- BackupManagement

### 0.9.3

- Vendor for export-import

### 0.9.2

- RBAC added, most már lehet rolenak capability-t adni hozzá

### 0.9.1

- Settings page átrakva kliens és hub oldalon is

### 0.9.0

- Beta verzió kiadása
