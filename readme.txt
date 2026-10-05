=== Csomagpiac for WooCommerce ===
Contributors: zsvdev
Tags: shipping, woocommerce, csomagpont, foxpost, mpl
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
WC requires at least: 8.5
WC tested up to: 11.1
Stable tag: 2.0.1
License: GPLv2 or later

Csomagpiac szállítási módok WooCommerce-hez: DPD, MPL, Foxpost (Packeta), Sameday és Pannon XP – térképes csomagpontválasztóval, címkenyomtatással, követéssel.

== Description ==

* Házhozszállítás (DPD, MPL, Sameday, Csomagpiac) és Pannon XP nagycsomag (dobozonként max. 39 kg).
* Csomagpontra szállítás (DPD Pickup, Foxpost/Packeta, MPL PostaPont, csomagautomata, posta, Sameday easybox) térképes, kereshető választóval a klasszikus és a blokkos pénztárban, mobilon is.
* Zónánkénti árak: alapár, súly és kosárérték szerinti sávok, ingyenes szállítás értékhatár vagy kupon alapján, maximális kosársúly, utánvét díj.
* Rendelésenként: címke készítése vagy csak adatküldés, több csomag, Pannon XP dobozok szerkesztése, felvételi cím, utánvét felülírása, automatából feladás.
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
