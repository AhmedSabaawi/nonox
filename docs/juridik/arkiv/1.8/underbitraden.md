# Underbiträden

Version 1.8 · gäller från 2027-01-18

*Arkiverad version.* Det här är version 1.8 som den publicerades, med uppgifterna om driftbolaget som de stod då. Den gäller för befintliga kunder från den 18 januari 2027 och för de kunder som godkände den, till dess att version 1.9 gäller för dem den 3 februari 2027. Den gällande versionen finns på [https://nonox.app/underbitraden](https://nonox.app/underbitraden).

De här underbiträdena behandlar personuppgifter för Stafe Development AB när vi driftar NONOX på https://nonox.app. Vi meddelar ändringar minst 30 dagar i förväg.

| Underbiträde | Vad | Var |
|---|---|---|
| Vultr Holdings | Server och databas som tjänsten körs på, och krypterade säkerhetskopior | Stockholm, Sverige |
| Laravel Holdings (Laravel Forge) | Administration av servern och driftsättning; har teknisk åtkomst till servern men lagrar inga uppgifter ur tjänsten | USA (EU–US Data Privacy Framework) |
| Mailgun Technologies (EU-region) | Utskick av e-post: inloggningskoder, fakturor, påminnelser, lönebesked; mottagning av e-post till inkorgen (in.nonox.app) när modulen Inkorg är påslagen; med modulen CRM: länkar för signering och kopior av signerade dokument, mötesinbjudningar, mottagning till +crm-adressen och, när vi har slagit på dem, utskick och mejl med mall från en egen avsändardomän med leveranshändelser (levererat, studs, klagomål) | EU |
| Europeiska kommissionen (VIES) | Kontroll av momsregistreringsnummer, bara när du begär det | EU |
| Bolagsverket | Hämtning av namn, adress och företagsform med ett organisationsnummer, bara när du begär det eller när du fyller i numret i ett tomt formulär. För en enskild firma är numret ägarens personnummer. Bolagsverket är en myndighet och källa, inte vårt underbiträde | Sverige |

**Bara om företaget själv slår på det:**

| Tjänst | Vad | Var |
|---|---|---|
| OpenAI, Anthropic eller Google (företagets eget val och egen nyckel) | Tolkning av kvitton och leverantörsfakturor i AI-modulen | Kan vara utanför EU/EES |
| Fortnox | Källa vid flytt från Fortnox; vi läser bara | Sverige |
| Enable Banking Oy (modulen Bank) | Läser saldon och transaktioner på de bankkonton företaget kopplar med BankID; NONOX kan inte betala | Finland (EU) |

**Inte underbiträden, men mottagare om företaget tillåter det (koppling till Google- eller Microsoft-kalender i CRM, inte tillgänglig ännu):** när en användare kopplar sin egen Google- eller Microsoft-kalender skriver NONOX användarens planerade CRM-aktiviteter dit (som standard bara typ och företag). Google och Microsoft är då företagets eller användarens egen leverantör, inte vårt underbiträde. Det kan bara ske om företaget har slagit på det under CRM:s inställningar. Google LLC och Microsoft Corporation är certifierade under EU–US Data Privacy Framework, och uppgifterna kan lagras utanför EU/EES.

**Inte underbiträde: Skatteverket.** När en användare loggar in hos Skatteverket från NONOX skickar NONOX momsdeklarationen och arbetsgivardeklarationen dit och hämtar svar, skattekontot och Skatteverkets meddelanden om företaget. Skatteverket är en myndighet och självständigt personuppgiftsansvarig för sin behandling, inte vårt underbiträde. Uppgifterna från Skatteverket tas bara emot på servrarna i Sverige. Se [integritetspolicyn](https://nonox.app/integritetspolicy), avsnitt 4.

**Inte underbiträden, men mottagare om företaget kopplar dem: AI-assistenter (inte tillgängliga ännu).** När ett företag kopplar en AI-assistent, till exempel Claude, ChatGPT eller Cursor, till NONOX genom NONOX API och MCP-servern, får assistentens leverantör det som assistenten läser med företagets nyckel. Leverantören är företagets eget val och behandlar uppgifterna enligt företagets avtal med den, inte vårt underbiträde. Den kan finnas utanför EU/EES. Se [integritetspolicyn](https://nonox.app/integritetspolicy), avsnitt 4.

**Kalenderlänk i CRM:** en kalenderlänk som en användare prenumererar på hämtas av den kalendertjänst användaren själv väljer. Den tjänsten är användarens eget val och inte vårt underbiträde.

