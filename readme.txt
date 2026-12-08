=== Csomagpiac for WooCommerce ===
Contributors: zsvdev
Tags: shipping, woocommerce, csomagpont, foxpost, packeta
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
WC requires at least: 8.5
WC tested up to: 11.1
Stable tag: 2.4.0
License: GPLv2 or later

Csomagpiac szállítási módok WooCommerce-hez: DPD, MPL, Foxpost, Packeta (külföldre) és Pannon XP – térképes csomagpontválasztóval, címkenyomtatással, követéssel.

== Description ==

* Házhozszállítás (DPD, MPL) és Pannon XP nagycsomag (dobozonként max. 39 kg).
* Packeta külföldre: házhozszállítás 22 európai országba, Packeta átvevőhely / Z-BOX (Szlovákia, Csehország, Románia) és partner átvevőpont (pl. Hermes, Econt, MRW, PostNord), a térképen a szállítási cím országának pontjaival.
* Csomagpontra szállítás (DPD csomagpont, Foxpost/Packeta, MPL PostaPont, MPL csomagautomata, postán maradó) térképes, kereshető választóval a klasszikus és a blokkos pénztárban, mobilon is.
* Zónánkénti árak: alapár, súly és kosárérték szerinti sávok, ingyenes szállítás értékhatár vagy kupon alapján, minimális és maximális kosársúly (a mód csak a megadott súlytartományban jelenik meg), utánvét díj.
* Rendelésenként: címke készítése vagy csak adatküldés, több csomag, Pannon XP dobozok szerkesztése, értékbiztosítás (Pannon XP, MPL), felvételi cím, utánvét felülírása, automatából feladás.
* Tömeges címkekészítés, adatküldés és nyomtatás (4 címke egy A4-es lapon) folyamatjelzővel.
* Automatikus státuszszinkron, rendelésstátusz a küldemény állapota szerint, követési hivatkozás az e-mailekben.
* HPOS (nagy teljesítményű rendeléstárolás) és blokkos pénztár támogatás.

== Installation ==

1. Telepítsd és kapcsold be a bővítményt (WooCommerce szükséges).
2. WooCommerce → Beállítások → Csomagpiac: add meg az API tokent, majd „Kapcsolat ellenőrzése”.
3. WooCommerce → Beállítások → Szállítás: add hozzá a Csomagpiac szállítási módokat a zónákhoz, és állítsd be az árakat.

== Frequently Asked Questions ==

= Milyen térképet használ a csomagpontválasztó? =

Alapértelmezésként OpenStreetMap csempéket (Leaflet). Nagy forgalmú boltnál érdemes kereskedelmi csempeszolgáltatót megadni a Csomagpontok és térkép fülön.

= Látja a vásárló az API tokent? =

Nem. A csomagpontok naponta a webshop adatbázisába töltődnek, a térkép innen kapja őket.

= Hogyan védettek a címkék? =

A címkék a `wp-content/uploads/csomagpiac-labels` mappába kerülnek véletlenszerű fájlnévvel, és az adminból jogosultság-ellenőrzéssel tölthetők le. Apache alatt a mappa `.htaccess` fájlja a közvetlen elérést is tiltja. Nginx alatt ezt egy szabály teszi meg:

`location ~* /wp-content/uploads/(csomagpiac-labels|csp-labels)/ { deny all; }`

== Changelog ==

= 2.4.0 =
* Új: minimális kosársúly a szállítási módoknál. A zónában felvett minden Csomagpiac szállítási módnál a meglévő „Maximális kosársúly” mellett megadható a „Minimális kosársúly” is (a bolt súlyegységében). A mód a pénztárban csak akkor jelenik meg, ha a kosárban lévő szállítandó termékek összsúlya a két határ közé esik (a határok is beleértve); üresen hagyott határnál nincs korlát. Így például a könnyű csomagok csomagpontra, a nehezek házhozszállítással vagy Pannon XP-vel küldhetők.

= 2.3.0 =
* Új: frissítések a GitHub kiadásokból. A bővítmény a WordPress saját frissítési rendszerét használja: ha a GitHubon (zsvdev/csomagpiac_woo) újabb kiadás jelenik meg, a Bővítmények és a Vezérlőpult → Frissítések oldalon a szokásos „Új verzió érhető el” sor jelenik meg, a bővítmény egy kattintással frissíthető, és a „Részletek” ablak a kiadás leírását mutatja. A Csomagpiac beállítások Általános fülén a „Frissítések” részben kikapcsolható, és látszik a telepített verzió, a legutóbbi ellenőrzés és az elérhető új verzió. A GitHubot legfeljebb 6 óránként kérdezi le (hiba után 1 óra múlva újra); csak a kiadás adatai töltődnek le, a boltról semmi nem kerül elküldésre.

= 2.2.0 =
* Új: Packeta szállítás külföldre (Csomagpiac API 1.6), két új szállítási móddal. „Packeta házhozszállítás (külföld)”: 22 európai országba, a célország alapértelmezett házhoz-partnerével. „Packeta csomagpont (külföld)”: Packeta átvevőhely / Z-BOX Szlovákiában, Csehországban és Romániában, illetve partner átvevőpont (pl. Hermes, Econt, Szlovén Posta, MRW, PostNord). A módok csak akkor jelennek meg a pénztárban, ha a Packeta engedélyezve van a Csomagpiac fiókban, a szállítási cím olyan külföldi ország, ahová a Packeta az adott módon szállít, és a kosár legfeljebb 15 kg.
* A csomagpontválasztó térképe Packetánál a szállítási cím országának pontjait mutatja. A Packeta pontok a napi pontszinkronnal töltődnek le, a háttérben, rövid lépésekben (a teljes lista több tízezer pont, egy kérésben nem férne bele a szerver időkorlátjába). A hazai pontok letöltése a bővítmény szállítóinak ponttípusaira szűkül, így a Packeta pontjai nem jönnek le kétszer. A Packeta fülön kiválaszthatók a csomagpontos országok: csak ezek pontjai töltődnek le, és csak ide választható a Packeta csomagpont mód. A Csomagpontok fül állapota a Packeta pontokat országonként mutatja. Javítva: a pontválasztó egy szinkron után akár egy óráig a böngészőben tárolt régi (pl. üres) listát mutatta; a lista URL-je most a pontlista verzióját is tartalmazza.
* Packetánál a csomag mérete is átmegy a Csomagpiacnak (API 1.9, packageSizes). A méret a rendelés legnagyobb termékének méreteiből jön; ha a termékeknek nincs mérete, a Packeta fülön megadható alapértelmezett méretből. A rendelés oldalán a „Csomagméret” mezőkben rendelésenként felülírható. Ha egyik sem ismert, méret nélkül megy. Az InPost csomagautomatáknál (Lengyelország) a méret kötelező: ha nem ismert, a címke a méret megadása után készíthető el.
* Packetánál küldeményenként egy csomag adható fel, a címzett e-mail címe és telefonszáma kötelező, az utánvét 5 Ft-ra kerekítve megy. Ahová a Packeta nem visz utánvétet (pl. Írország, Franciaország, Hollandia, Hermes átvevőhely), ott az utánvétes fizetési módok a pénztárban rejtve maradnak. Ha a Packeta csak a 15 kg-os súlykorlát miatt nem választható, a kosár és a pénztár ezt jelzi („A Packeta szállítás legfeljebb 15 kg-ig választható, a kosár súlya … kg.”).
* A Packeta fülön „Elérhetőség” kártya mutatja, hogy a Packeta engedélyezve van-e a fiókban, hány országba szállít, és ha a fiókban nincs engedélyezve az utánvét (vagy csak egyes kézbesítési módoknál nincs), azt is. Javítva: az Általános fül „Engedélyezett szállítók” sorából és a Napló diagnosztikájából hiányzott a Packeta (a külföldi csomagkezelők nem szerepelnek a fiók szállítólistájában).

= 2.1.5 =
* Új: értékbiztosítás a Pannon XP és az MPL küldeményekhez. Szállítónként bekapcsolható (Pannon XP fül, illetve Általános → „MPL értékbiztosítás”), hogy minden küldemény a rendelt termékek értékére (kedvezménnyel, áfával, szállítási díj nélkül) legyen biztosítva, a szállítói korlátig: Pannon XP 500 000 Ft, MPL 1 000 000 Ft, MPL csomagautomatába 500 000 Ft, csomagautomatából feladva 400 000 Ft. A rendelés oldalán a „Biztosított áruérték (Ft)” mezőben az érték rendelésenként felülírható, 0-val a biztosítás kikapcsolható. A díj a biztosított érték százaléka. A többi szállító (DPD, Foxpost/Packeta) nem támogatja, náluk a mező nem jelenik meg.
* Javítva: a Pannon XP dobozonkénti súlyhatára 39 kg helyett 600 kg-nak (a raklap határának) látszott, ezért a bővítmény nem bontotta több dobozra a 39 kg-nál nehezebb rendeléseket, és a Csomagpiac az ilyen küldeményt elutasította. A dobozkorlát most a fiók maxBoxWeightKg adatából jön (39 kg); a rendelés oldalán a dobozsúly mező is ehhez igazodik.

= 2.1.4 =
* Javítva: a Foxpost bővítmény mellett a pénztár „Hiba történt a rendelés feldolgozása során” üzenettel leállt, ha Csomagpiac szállítási mód (pl. MPL) volt kiválasztva, mert a Foxpost a szállítási mód init() metódusát hívta, ami hiányzott. A szállítási módok most rendelkeznek init() metódussal.

= 2.1.3 =
* Javítva: a klasszikus pénztárban a csomagpont sor „Az átvételipont-választó betöltése…” szövegnél maradt, ha a pénztároldal tartalma blokkos pénztárnak látszott (pl. oldalépítő vagy egyedi sablon miatt), és a választó szkriptje nem töltődött be. A szkript most mindig betöltődik, amikor a klasszikus összesítő kirajzolja a csomagpont sort.

= 2.1.2 =
* Javítva: a küldeménystátusz-szinkron a régi (nem HPOS) rendeléstárolón az utolsó 60 nap összes rendelését vette, a küldemény nélkülieket és a már lezárt (kézbesített, visszaküldött) küldeményeket is. Most csak a nyitott küldeményeket ellenőrzi, és nem ír fölösleges hibát a naplóba.
* Új: „Szinkronizálás most” gomb a Követés és státuszok fülön, az utolsó és a következő szinkron idejével.

= 2.1.1 =
* Javítva: az MPL szállítási módok „Feladás csomagautomatából” beállításánál minden módnál a csomagautomata korlátai (és elavult, 400 000 Ft-os érték- és utánvéthatár) látszottak. Most minden mód a saját szabályait mutatja: házhoz 40 kg, postán maradó 30 kg (egyes postákon 20 kg), PostaPont 20 kg, csomagautomata 20 kg és 50 × 31 × 35 cm; érték és utánvét legfeljebb 2 000 000 Ft, csomagautomatára 500 000 Ft. Automatából feladva legfeljebb 20 kg és 50 × 31 × 35 cm, egy csomag.

= 2.1.0 =
* Kivezetve: a „Csomagpiac házhozszállítás”, a „Sameday házhozszállítás” és a „Sameday easybox” szállítási mód (a Sameday szállító már nem érhető el). A zónákban és a pénztárban nem jelennek meg; a velük korábban leadott rendelések küldeményei továbbra is kezelhetők (címke, követés, státusz, törlés).
* Átnevezve: „DPD Pickup pont” → „DPD csomagpont”. A frissítés a zónákban az alapértelmezett nevet automatikusan átírja, az egyedi neveket megtartja.

= 2.0.1 =
* Javítva: a Pannon XP dobozok súlymezője a rendelés oldalsávjában túl keskeny volt, a többjegyű vagy tizedes súly (pl. 12.5) csonkolva látszott.

= 2.0.0 =
* Teljesen újraírt, moduláris kód (PHP 8.1+), egyetlen helyen leírt szállítói adatokkal.
* Új: Pannon XP nagycsomag szállítási mód (API 1.2), szerkeszthető dobozokkal és véglegesítéssel.
* Új: térképes, kereshető csomagpontválasztó (Leaflet + marker-klaszter), nyitvatartással és „Saját helyzetem” gombbal, mobilra optimalizálva.
* Új: zónánkénti beállítások; a korábbi globális árak és sávok automatikusan átkerülnek a meglévő zónákba.
* Új: ingyenes szállítás értékhatár, maximális kosársúly, beállítható utánvétes fizetési módok, A4/A6 címke, egyoldalas vagy 4-es tömeges nyomtatás.
* Új: WooCommerce → Beállítások → Csomagpiac fül kapcsolatteszttel és csomagpont-szinkron állapottal.
* Új: Napló fül – a hibák és fontos események (API hibák, címkekészítés, szinkronok, elutasított rendelésleadás, PHP hibák) naplózva, az adminból letölthetők környezeti összefoglalóval együtt; opcionális részletes API naplózás. A token sosem kerül a naplóba.
* Új: blokkos pénztárban a csomagpont kötelező (kliens- és szerveroldali ellenőrzés), az utánvét díja fizetési mód váltáskor frissül.
* Biztonság: jogosultság- és nonce-ellenőrzés minden admin műveletnél; a címkék védett mappába kerültek, és csak bejelentkezett, jogosult felhasználó töltheti le őket.
* HPOS: a rendelés doboz, a lista oszlop és a státuszszinkron az új rendelésképernyőn is működik.
* Javítva: státuszszinkron lapozás, az első csomagpont nem volt kiválasztható, UTF-8 csonkolás, utánvét kerekítés, címke törlése után megmaradó adatok, és több PHP figyelmeztetés.
* A régi rendelések adatai (címke, státusz, csomagpont) változatlanul megmaradnak.

= 1.6.0 =
* Tömeges műveletek folyamatjelzővel, státuszszinkron.
