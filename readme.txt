=== KafeKing – Moje permanentky ===

Kavárny si v Můj účet vytvoří permanentky. Obsluha je na mobilu vydává
(QR kód nebo e-mail, i jako dárek) a načtením karty odečítá položky.
Zákazník si permanentku uloží do Google Wallet nebo Apple Wallet.

== Instalace ==
1. Pluginy → Přidat nový → Nahrát plugin → kafeking-permanentky.zip → Aktivovat.
   Vyžaduje WooCommerce.
2. Majitel kavárny najde správu v Můj účet → Moje permanentky.
3. Pokud by adresy /obsluha/…, /permanentka/… nebo /muj-ucet/moje-permanentky/
   hlásily 404, otevřete Nastavení → Trvalé odkazy a jen klikněte na Uložit.
4. Stránka pro obsluhu potřebuje HTTPS, jinak prohlížeč nepustí fotoaparát
   (ruční zadání kódu funguje vždy).

== Google Wallet a Apple Wallet ==
Nastavení → Permanentky (jen správce webu).
- Google Wallet: Issuer ID z Google Pay & Wallet Console a klíč (JSON)
  servisního účtu s povoleným Google Wallet API. Servisní účet přidejte
  v konzoli Wallet jako uživatele.
- Apple Wallet: účet Apple Developer, Pass Type ID, Team ID, certifikát .p12
  s heslem a certifikát Apple WWDR (G4) v .pem. Soubory dejte na server mimo
  veřejnou složku webu a zadejte k nim cesty.
Bez nastavení permanentky fungují dál, jen bez tlačítek pro Wallet.

== Adresy ==
Stránka pro obsluhu: vasweb.cz/obsluha/<tajny-kod>/
Permanentka zákazníka: vasweb.cz/permanentka/<tajny-kod>/
Jiné prefixy nastavíte ve wp-config.php:
    define( 'KKP_STAFF_SLUG', 'pokladna' );
    define( 'KKP_CARD_SLUG', 'karta' );
(potom znovu uložte Trvalé odkazy). Pozor: změna rozbije už rozdané odkazy.

== Bezpečnost ==
- Stránku pro obsluhu chrání jen tajný odkaz (24 znaků). Když se dostane ven,
  majitel vytvoří v Moje permanentky nový a starý okamžitě přestane platit.
- Obsluha vidí a odečítá jen karty své kavárny.
- Odečet je atomický: dvě souběžná načtení neodečtou víc, než na kartě zbývá.
- Limity: 30 neplatných odkazů z jedné IP za hodinu, 600 načtení/odečtů
  a 120 vydání za hodinu na jeden odkaz obsluhy.

== Správa ==
Všechny druhy permanentek vidíte v administraci v sekci „Permanentky“.
Limit: 20 druhů na účet (KKP_MAX_PASSES ve wp-config.php).
Vydané karty a historie jsou v tabulkách wp_kkp_cards a wp_kkp_log.

== Poznámky ==
- E-maily se posílají přes wp_mail(). Pokud z webu e-maily nechodí, použijte SMTP plugin.
- QR kódy generuje knihovna chillerlan/php-qrcode, čtení QR v prohlížeči jsQR.
- Vyžaduje PHP 7.4+ s rozšířeními gd a mbstring; pro Apple Wallet navíc openssl a zip.
