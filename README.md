# KafeKing – Moje permanentky

WordPress plugin pro e-shop kafeking.cz. Majitel kavárny si v sekci **Můj účet → Moje permanentky** (WooCommerce) vytvoří permanentky, například „Kávová 10+1“. Obsluha kavárny je na mobilu vydává zákazníkům a načtením karty z nich odečítá položky. Zákazníci nemusí stahovat žádnou aplikaci: permanentka se jim uloží do Google Wallet nebo Apple Wallet.

## Co plugin umí
- **Můj účet → Moje permanentky**: seznam permanentek, souhrnná čísla, odkaz a QR kód pro obsluhu, název kavárny na kartách.
- **Úprava permanentky**: název, popis, položky k odečtu, počet + navíc zdarma, cena, platnost ve dnech od prvního použití (nebo bez omezení), nejvýš jeden odečet za den, 6 vzhledů karty, živý náhled karty.
- **Vydané karty**: hledání, filtry (aktivní, vyčerpané, prošlé, zneplatněné), historie každé karty, ruční úprava zůstatku, nové odeslání odkazu e-mailem, zneplatnění.
- **Stránka pro obsluhu** `/obsluha/<tajny-kod>/` (bez přihlášení, záložka v mobilu): otevře se na načtení karty fotoaparátem (QR) nebo ručním zadáním kódu, obsluha vybere položku a odečte ji. Na záložce Vydat zvolí permanentku a předá ji QR kódem, nebo ji pošle e-mailem, i jako dárek se jménem dárce a vzkazem.
- **Stránka permanentky zákazníka** `/permanentka/<tajny-kod>/`: karta s QR kódem, zůstatek, platnost, historie a tlačítka Apple Wallet / Google Wallet.
- **Google Wallet**: odkaz „Uložit do Google Wallet“ a po každém odečtu se zůstatek v peněžence sám aktualizuje.
- **Apple Wallet**: podepsaný soubor .pkpass. Zůstatek v Apple Wallet odpovídá okamžiku přidání, aktuální je vždy na stránce permanentky (odkaz je na zadní straně karty).

## Struktura
- `kafeking-permanentky.php` – hlavní soubor pluginu
- `includes/` – data, karty, účet, obsluha, stránka zákazníka, Wallet, nastavení, e-maily, QR
- `templates/` – stránka pro obsluhu a stránka permanentky
- `assets/` – CSS a JS (+ `vendor/jsQR.js` pro čtení QR kódů v prohlížeči, licence Apache 2.0)
- `vendor/` – knihovny z Composeru (chillerlan/php-qrcode); jsou součástí repozitáře, aby šel plugin rovnou zabalit a nainstalovat

## Instalace
Obsah repozitáře zabalte do ZIPu se složkou `kafeking-permanentky/` a nahrajte ve WordPressu přes Pluginy → Přidat nový → Nahrát plugin. Podrobnosti v `readme.txt`.
