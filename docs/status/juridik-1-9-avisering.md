# Avisering: juridiska dokument version 1.9

Status: **underlag för aviseringsmejlet, inte skickat.** Skrivet 2026-12-04. Ingen jurist har
granskat texterna; varje dokument i `docs/juridik` säger det själv. Mejlet skrivs av ägaren utifrån
listan nedan, och skickas först som förhandsgranskning till ägaren.

Version 1.9 publiceras 2026-12-05. Villkoren, biträdesavtalet och underbiträdeslistan gäller för
nya kunder från 2026-12-05 och för befintliga kunder från 2027-02-03 (60 dagars varsel, villkoren
§12); fram till dess gäller 1.8 (från 2027-01-18) respektive 1.7 för dem, och de tidigare
versionerna finns kvar på `/villkor/version/1-8` med flera. Ett befintligt företag som kopplar
Stripe före 2027-02-03 godkänner 1.9 med en kryssruta. Integritetspolicyn är information, inte ett
avtal, och gäller från 2026-12-05 för alla (förra versionen var 1.8.1).

Driftbolaget nämns inte här; mejlet fyller i `{foretag}`, `{orgnr}` och `{adress}` som sidorna gör.

## Ändringar i 1.9 jämfört med 1.8

**Till kundens nackdel** betyder att ändringen ger kunden en ny skyldighet eller att något kan
raderas eller göras utan att kunden själv gör det. Sådana ändringar ska stå rakt ut i mejlet, inte
bara som en länk (samma skäl som i aviseringen av 1.6, se
[integritetspolicy-skatteverket-avisering.md](integritetspolicy-skatteverket-avisering.md)): en
ändring som kunden inte har fått klar information om riskerar att inte bli en del av avtalet, eller
att jämkas enligt avtalslagen 36 §. Vid en ändring till nackdel får kunden säga upp avtalet till
2027-02-03 och få tillbaka förbetald avgift för tiden därefter (villkoren §12).

### Allmänna villkor

1. **NONOX Connect** (§1 och §5) är nu alla kopplingar som kunden själv slår på, till exempel
   Peppol, Skatteverket, bankkopplingar och Stripe. Tar leverantören betalt av oss betalar kunden
   leverantörens pris plus 10 %, som förut; tar leverantören inget betalt kostar kopplingen
   ingenting. Inte till nackdel.
2. **Ny regel om massutskick för signering** (§2): massutskick för signering får inte användas för
   marknadsföring utan stöd i marknadsföringslagen eller för skräppost. **Till nackdel** (en ny
   skyldighet för kunden, om än liten).
3. Sidan visar för vilka och från vilken dag versionen gäller, och länkar till tidigare versioner.
   Inte till nackdel.

### Personuppgiftsbiträdesavtalet

4. **Signering beskrivs för alla dokument**, inte bara offerter och avtal i CRM: offerter, avtal,
   prisavtal, ändrings- och tilläggsarbeten och egna PDF-dokument, med flera undertecknare,
   kopiemottagare, kontroll med kod, fält i dokumentet, massutskick från en fil, mallar och kopian
   efter signering. Avtalet räknar upp vilka uppgifter som sparas. Inte till nackdel.
5. **Signeringar raderas automatiskt när bevarandetiden har gått ut**, om kunden inte har satt en
   bevarandespärr: räkenskapsinformation efter sju år räknat enligt bokföringslagen, andra signerade
   dokument efter den tid kunden väljer (7–25 år, förvalt 10 år), ett signerat avtal tidigast när
   samma tid har gått efter att avtalet slutade gälla, signeringar som aldrig blev klara efter 12
   månader och ett uppladdat dokument som aldrig skickas efter 90 dagar. **Till nackdel** (uppgifter
   raderas utan att kunden själv gör det; ladda ner det som ska sparas längre, eller sätt en
   bevarandespärr).
6. **Hjälp med den registrerades rättigheter vid signering** (punkt 7): kunden kan söka fram allt
   om en undertecknare, ta ut ett registerutdrag och radera. En signering som är ute dras tillbaka
   om en undertecknare begär radering; signerade dokument som är räkenskapsinformation eller bevis
   om ett avtal raderas inte inom bevarandetiden. Kunden bedömer begäran och svarar. Inte till
   nackdel.
7. **Återkommande intäkter och Stripe** (modulen NONOX SaaS): ändamålet, de registrerade och vilka
   uppgifter som hämtas från kundens eget Stripe-konto med en nyckel som bara kan läsa. Stripe är
   kundens egen leverantör, inte vårt underbiträde. **Till nackdel** i en del: 90 dagar efter att
   kopplingen avslutats raderas de hämtade objekten och Stripe-kundernas namn, e-post, adress och
   momsnummer töms.
8. **Planering**: scheman, tillgänglighet, byten, frånvaro (bara "Frånvarande"), uppgifter på
   passen, meddelanden till personalen med läs- och bekräftelsetider, schemaförslag, kostnadsställen,
   bemanningsbehov, budget för personalkostnaden, attest av arbetad tid och schemat över flera
   företag. **Till nackdel** i en del: schemaförslag raderas efter 90 dagar, och uppgifter på passen
   och meddelanden tolv månader efter att de gällde. Avtalet säger också att kunden bör bedöma om en
   konsekvensbedömning krävs och om införandet ska förhandlas eller personalen informeras
   (medbestämmandelagen); det är kundens ansvar redan i dag, men det bör stå i mejlet.
9. **Funktioner som redan fanns men inte stod i avtalet**: körjournal, kök (personalmat), lager,
   inköp och tillverkning (inköpsorder, inköpsanmodan, försändelser, batch- och serienummer,
   planeringskalendern i verkstaden), attestflöden, avstämning mot inköpsorder, godkännande av
   priser under lägsta täckningsgrad, dokument, behörighet per kostnadsställe och projekt, sparade
   rapporter, koncernredovisning och prislistor och prisavtal. **Till nackdel** i en del: mottagarens
   namn och adress, transportören och spårningsnumret på en försändelse töms i slutet av sjunde
   kalenderåret efter att den skickades. Inom en koncern visas namnet på den som körde
   konsolideringen eller bokade i koncernjournalen för dem som ser koncernen, också i de andra
   företagen.

### Underbiträden

10. **Inga nya underbiträden.** Stripe står som "inte underbiträde": kundens egen leverantör när
    kunden kopplar sitt Stripe-konto. Inte till nackdel.
11. Raden för e-posttjänsten beskriver vad den nu skickar: länkar, koder, påminnelser och kopior vid
    signering, inköpsorder till leverantörer och aviseringar om nya meddelanden om schemat (utan
    texten). Ingen ny mottagare. Inte till nackdel.

### Integritetspolicyn (1.8.1 → 1.9)

12. Stycke om Stripe: NONOX hämtar kunder och prenumerationer från ett företags eget Stripe-konto
    med en nyckel som bara kan läsa och lämnar inte ut uppgifter till Stripe. Inte till nackdel.
13. Signering: den som signerar ett dokument som ett företag har skickat via NONOX, eller får en
    kopia, vänder sig till det företaget; ett signerat dokument kan behöva sparas i flera år.
    Inte till nackdel.

### Det som inte ingår i 1.9

Försegling, långtidsvalidering, kontrollsidan, underskrift hos en extern tjänst och BankID är
avstängda på nonox.app och beskrivs inte. Deras texter finns i
`docs/juridik/utkast-1.9-signering.md` (C2, C3) och förs in i en senare version innan de slås på.
MCP-servern, Skatteverket, kalenderkopplingen och Bank beskrivs som förut, med "inte tillgänglig
ännu" där det gäller.

## Öppna frågor

Nya frågor till juristen: 39–48 i [fragor-till-jurist.md](../juridik/fragor-till-jurist.md),
särskilt 39 (det som byggdes efter 1.8 medan 1.7 och 1.8 gäller för befintliga kunder) och 47
(hur länge godkännanden under lägsta täckningsgrad sparas).
