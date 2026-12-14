# Enkel kursanmälan med Swish

Ett WordPress-plugin för kurser där varje kurs sköts separat: egen anmälningslista, eget välkomstmail, utskick och maillista.

## Funktioner

- Kurser med rubrik, formaterad beskrivning, pris och flera kurstillfällen med max antal deltagare
- Kategorier med egna betalregler (t.ex. 100 % direkt eller 20 % i föranmälningsavgift)
- Kursansvarig (WordPress-användare) som får mail vid varje anmälan
- Eget välkomstmail per kurs med kortkoder, och en standardmall
- Kopplade informationssidor, med standardsidor för "Anmälan och betalningsvillkor" och "Ångerrätt och inställd kurs" som väljs i inställningarna och "I samarbete med" med loggor
- Valbart krav på personnummer per deltagare, sparat krypterat
- Per kurs i admin: anmälningslista, ny anmälan, CSV-export, avbokning, utskick och maillista med avregistreringslänk
- Anmälan med namn, e-post och telefon, och per kurs valbar adress (fråga inte, frivillig eller krävs)
- Fullbokade tillfällen och kurser märks tydligt med "Fullbokat" i listorna och på kurssidan
- Antal deltagare i formuläret begränsas till de lediga platserna på valt tillfälle
- Kursens adress (slug) kan ändras i kursinställningarna; å, ä och ö blir a, a och o
- Swish-länk och QR-kod på tacksidan
- Valfri koppling till The Newsletter Plugin: den som vill ha information om kommande kurser läggs automatiskt i vald nyhetsbrevslista
- Visningssida: en egen designad sida som mall för kurserna, för alla kurser eller per kategori
- Shortcodes med samma utseende: `[enkel_kurslista]` (en rad per kurs med nästa tillfälle) och `[enkel_kursdatumlista]` (en rad per kommande tillfälle), båda med `kategori="slug"`, samt `[enkel_kurs]` för visningssidan

## Kodstruktur

| Fil | Ansvar |
| --- | --- |
| `includes/class-eka-db.php` | Tabeller och uppgradering |
| `includes/class-eka-core.php` | Kurstillfällen, platser, betalregler, personnummer, kryptering |
| `includes/class-eka-courses.php` | Kurser, kategorier och redigeringsrutor |
| `includes/class-eka-mailer.php` | Välkomstmail, avisering och kortkoder |
| `includes/class-eka-registration.php` | Skapar anmälningar från webbplatsen och från administrationen |
| `includes/class-eka-admin.php` | Översikt, kurssida, utskick, maillista, inställningar |
| `includes/class-eka-frontend.php` | Kurssida, anmälan, tacksida, avregistrering |
| `includes/class-eka-display.php` | Visningssida och shortcoden `[enkel_kurs]` |
| `includes/class-eka-newsletter.php` | Koppling till The Newsletter Plugin |
| `includes/class-eka-updater.php` | Uppdateringar från GitHub-releaser |

## Installation

Ladda ner ZIP-filen från den senaste releasen och installera den via **Tillägg → Lägg till nytt → Ladda upp tillägg** i WordPress.

## Visningssida

Som standard visas en kurs med temats mall för enskilda inlägg. Vill du styra utseendet:

1. Skapa en vanlig sida, designa den som du vill och lägg `[enkel_kurs]` där kursen ska visas.
2. Välj sidan som **Visningssida** under **Kurser → Inställningar**. En kategori kan ha en egen visningssida som gäller före standardsidan.

När en kurs öppnas används sidans innehåll och sidmall. Kurserna behåller sina adresser (`/kurser/...`), så länkar i mail, kurslistor och tacksidan fungerar som tidigare.

| Shortcode | Visar |
| --- | --- |
| `[enkel_kurs]` | Beskrivning, samarbetspartner, informationssidor och anmälningsformulär |
| `[enkel_kurs del="bild,pris"]` | Valda delar: `titel`, `bild`, `beskrivning`, `utdrag`, `pris`, `tillfallen`, `partners`, `information`, `formular` |
| `[enkel_kurs id="123"]` | En viss kurs, på vilken sida som helst |

Tackrutan med Swish visas automatiskt vid den första `[enkel_kurs]` på sidan. Visningssidan behöver vara byggd med blockredigeraren eller den klassiska redigeraren. Sidbyggare som Elementor fungerar inte som visningssida.

## Uppdateringar

Från version 2.0.0 hämtar pluginet själv nya versioner från repositoryts GitHub-releaser. En ny version syns under **Tillägg** som vanligt och kan installeras med **Uppdatera nu**. Klicka **Aktivera automatiska uppdateringar** på pluginets rad för att låta WordPress installera nya versioner själv. Länken **Sök efter uppdatering** på samma rad tvingar fram en kontroll direkt (annars kontrolleras GitHub var sjätte timme).

Webbplatser som har 1.1.0 eller äldre saknar uppdateraren och måste uppdateras manuellt en gång.

## Släppa en ny version

1. Höj versionsnumret på tre ställen: `Version:` och `EKA_VERSION` i `enkel-kursanmalan.php`, samt `Stable tag:` i `readme.txt`.
2. Committa och slå ihop till `main`.
3. Tagga och pusha:

   ```
   git tag v2.1.0
   git push origin v2.1.0
   ```

GitHub-flödet `.github/workflows/release.yml` kontrollerar att versionsnumren stämmer med taggen, kontrollerar PHP-syntaxen, bygger `enkel-kursanmalan-v2.1.0.zip` och skapar releasen. Webbplatserna hittar den sedan själva.

## Support

Fel och önskemål rapporteras via repositoryts GitHub Issues.

## Licens

GPL-2.0-or-later. Copyright Websmedjan.
