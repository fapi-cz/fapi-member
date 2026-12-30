# FAPI Member 2.x pro správce členského webu

FAPI Member určuje, kdo na vašem webu ve WordPressu uvidí kurz, lekci nebo část
stránky. FAPI se stará o prodej a podle nastaveného pravidla předá pokyn k udělení
přístupu. Člen se přihlašuje svým účtem na vašem webu.

## První kurz od začátku do konce

Představte si kurz **Fotografování** s nástěnkou, lekcí **Portrét** a bonusem
**Retuš**. Nástěnku uvidí každý účastník. Portrét se má otevřít třetí den
po registraci a Retuš dostanou jen kupující dražší varianty.

1. Ve WordPressu připravte veřejné stránky pro přihlášení a informaci o chybějícím
   přístupu. Na první vložte `[fapi-member-login]`. Vytvořte zvlášť nástěnku a obě
   stránky s výukou. Dokud je nezamknete, mohou být publikované lekce veřejné.
2. Aktivujte FAPI Member. V **FAPI Member → Členské sekce → Sekce / úrovně**
   založte sekci Fotografování a pod ní úrovně Portrét a Retuš.
3. V editoru každé stránky otevřete panel **FAPI Member → Přiřazené sekce a úrovně**.
   Nástěnce přiřaďte Fotografování, stránce Portrét pouze Portrét a stránce Retuš
   pouze Retuš. Změny na každé stránce uložte.
4. V nastavení sekce vyberte přihlašovací stránku, nástěnku jako stránku po
   přihlášení a stránku pro návštěvníky bez přístupu. Společné cíle najdete
   v **Členské sekce → Společné**. Veřejné pomocné stránky nechte odemčené,
   aby se návštěvník nedostal do smyčky přesměrování.
5. U úrovně Portrét nastavte odemčení po třech dnech a hodinu. U Retuše
   nepovolujte automatické odemčení ani odemčení tlačítkem.
6. V **FAPI Member → Propojení** vytvořte klíč s názvem FAPI. Hned ho zkopírujte.
   Ve FAPI v **Nastavení → Propojení aplikací → FAPI Member** otevřete propojení
   svého webu nebo ho přidejte. Zvolte **FAPI Member 2.4 a vyšší**, zkontrolujte
   HTTPS adresu webu, vložte klíč a klikněte na **Uložit**.
7. Ve FAPI nastavte pravidlo pro správný produkt, událost a cílový web. Pro
   přístup po úhradě zvolte událost zaplacení. Základní variantě přiřaďte
   Fotografování a dražší variantě Retuš. Přidáním Retuše získá člen automaticky
   i Fotografování. Zkontrolujte délku přístupu a šablony zpráv.
8. Vyzkoušejte samostatný účet běžného člena. Ověřte přihlášení, přímou adresu
   každé lekce, chování před odemčením i po něm a přístup po odhlášení.

| Kdo otevře stránku | Nástěnka | Portrét | Retuš |
| --- | --- | --- | --- |
| Odhlášený návštěvník nebo účet bez členství | Ne | Ne | Ne |
| Člen základní varianty před odemčením | Ano | Ne | Ne |
| Člen základní varianty po odemčení | Ano | Ano | Ne |
| Člen dražší varianty před odemčením | Ano | Ne | Ano |
| Člen po skončení všech přístupů | Ne | Ne | Ne |

**Častá chyba** je zaškrtnout u bonusu současně Fotografování i Retuš. Stačí
splnit kteroukoli z vybraných podmínek. Bonus by pak viděl každý člen kurzu.

## Co rozhoduje o přístupu

- **Uživatelský účet** slouží k přihlášení. Samotný účet ani role **Člen (FAPI)**
  nezpřístupní žádnou konkrétní sekci.
- **Sekce** sdružuje stránky a úrovně. Členství v sekci otevře stránky přiřazené
  přímo sekci. Další úrovně získává člen samostatně, podle času nebo tlačítkem.
- **Úroveň** může mít vlastní stránky, odemykání i e-maily. Přidáním úrovně
  získá člen také přístup do nadřazené sekce. Při uložení se platnost sekce
  může rozšířit podle nejčasnějšího začátku a nejpozdějšího konce jejích úrovní.
  Neomezená úroveň může prodloužit sekci na neurčito. Ostatní úrovně se tím
  samy nepřidají.
- **Platnost** musí začít a nesmí skončit. Budoucí členství se může zobrazovat
  ve správě dřív, než držitele pustí na stránku. Pro odebrání přístupu
  zkontrolujte i zbývající úrovně, jiné sekce a pravidla pro celý typ obsahu.

### Stránky, příspěvky a části stránek

V nastavení sekce nebo úrovně lze přiřadit jednotlivé stránky, příspěvky
a podporované vlastní typy obsahu. Přiřadíte-li celý vlastní typ, pravidlo platí
i pro nově vytvořené položky tohoto typu. Odškrtnutím jednotlivé stránky
nezrušíte pravidlo pro celý typ. Stránka bez jakéhokoli pravidla zůstane
z pohledu FAPI Member volně přístupná.

Při filtrování a stránkování seznamu se výběr zachová. Tlačítko **Uložit**
uloží i změny u položek, které právě nevidíte. Pokud jste ve starší verzi
před uložením změnili filtr, zkontrolujte, že omezení odpovídají vašemu výběru.

Pokud jste dříve přiřadili typ s podtržítkem nebo číslicí na začátku
(například `lesson_type`), mohl se uložit zkráceně. Pokud jste zároveň
vybrali stránku s ID `42` a typ s názvem `42`, mohlo se uložit jen jedno
z obou omezení. V sekci nebo úrovni zkontrolujte výběr, zaškrtněte všechny
požadované stránky i typy a uložte nastavení znovu.
U nově vytvořené položky ověřte v anonymním okně, že se nepřihlášený
návštěvník k obsahu nedostane.

Správce s oprávněním měnit nastavení webu prochází přes omezení celé stránky.
Omezení platí i pro **statickou úvodní stránku webu**. Pokud ji zamknete,
vyberte pro návštěvníky bez přístupu jinou, veřejně přístupnou stránku.
Přílohy a některé interní typy obsahu editorů se v nabídce nezobrazují.

Chcete-li na veřejné stránce ukázat členům lekci a ostatním nabídku ke koupi,
omezujte jednotlivé bloky. U lekce zvolte zobrazení členům vybraných sekcí nebo
úrovní. U nabídky použijte opačnou podmínku.

- V **Gutenbergu a Elementoru** prázdný výběr sekcí a úrovní neomezuje
  zobrazení daného prvku. V Gutenbergu dál platí omezení nadřazené skupiny.
  Vnořený blok je může zpřísnit, ale nemůže znovu zobrazit skrytou skupinu.
- V **Divi 4, Divi 5 a MioWebu** zvolte pro veřejné zobrazení **Zobrazit vždy**.
  Při volbě **Zobrazit když je členem** zůstane prvek nepřihlášeným návštěvníkům
  skrytý i s prázdným výběrem.

Výsledek kontrolujte mimo editor jako přihlášený člen i jako host.

Omezení stránky samo o sobě nechrání přímou adresu souboru nahraného do médií,
kopie obsahu v mezipaměti ani obsah poskytovaný jinou službou. U placených
souborů ověřte přímé odkazy. Zkontrolujte také výpisy, vyhledávání, kanály
a další rozhraní webu. Stránky s osobními údaji, tlačítky nebo různým obsahem
pro jednotlivé členy vyřaďte ze sdílené mezipaměti.

## Jak vznikne a prodlouží se členství

### Důležitá změna od verze 2.4.2

**Po aktualizaci nastavte klíč podle kroku 6.** Dokud ho neuložíte také
v prodejním systému, nové nákupy ani prodloužení se do členství nepromítnou.
Dosavadní členství zůstávají platná. Ve FAPI v **Nastavení → Propojení aplikací
→ FAPI Member** upravte původní propojení webu, aby dál fungovala pravidla
navázaná na jeho ID. Zvolte **FAPI Member 2.4 a vyšší**, vložte klíč a klikněte
na **Uložit**. Poté už toto propojení nelze přepnout zpět na 2.3. Ostatní weby
mohou dál používat původní verzi, dokud je také neaktualizujete. Zkontrolujte
objednávky z doby přechodu a po nastavení znovu odešlete neúspěšné pokyny.

Pro Make, další účet FAPI nebo vlastní obchod vytvořte vždy samostatný klíč.
Každý umožňuje vytvořit člena a přidat či prodloužit přístup do všech úrovní
webu. Celý klíč se zobrazí jen jednou. Při výměně vytvořte další, uložte ho
do služby a vyzkoušejte spojení. Potom zrušte starý klíč. Ostatní služby
budou fungovat dál. Při úniku klíče ho zrušte ihned.

V Make nebo vlastní aplikaci nastavte [odeslání přes HTTP](README.md#předání-členství).
Při opakování požadavku zachovejte stejný klíč i ID události. Nové platbě
přiřaďte nové ID. K tomuto propojení nepotřebujete účet FAPI.

Pokud vlastní aplikace dosud přidávala členství přes API v2 se společným tokenem
webu, převeďte ji před aktualizací na 2.4.4 na výše popsané předání s vlastním
klíčem. Propojení, která už používají samostatné klíče, fungují dál beze změny.

Pro výběr prodejních formulářů a kontrolu licence můžete v části **Propojení**
připojit až pět účtů FAPI pomocí e-mailu a API klíče účtu FAPI.
Tento klíč slouží jen pro přístup pluginu do FAPI.

### Po prodeji ve FAPI

Vložení prodejního formuláře zobrazí nabídku na webu. Přístup vzniká až po
zpracování pokynu pro konkrétní sekci nebo úroveň. O tom, **kdy** FAPI pokyn
odešle, rozhoduje nastavená událost a podmínky pravidla. Pouhé propojení účtu
nezpřístupní kurz všem dosavadním zákazníkům.

Plugin podle e-mailu vyhledá existující účet ve WordPressu. Pokud ho nenajde,
zkusí e-mail jako přihlašovací jméno. Novému uživateli vytvoří účet a heslo.
Stávajícímu uživateli heslo nemění. FAPI ověří uplatnění voucheru a předá
pluginu e-mail člověka, který ho uplatnil. Plugin kontroluje klíč a ID události přímo na webu.

| Situace | Jak se určí konec |
| --- | --- |
| Nové členství na určitý počet dní | Dny se přičtou k okamžiku založení. |
| Další platba za tutéž dosud platnou úroveň | Dny se přičtou k dosavadnímu konci. Stejná událost doručená stejným klíčem podruhé už další dny nepřidá. |
| Předchozí členství už skončilo | Nová doba běží od nového založení. |
| Počet dní není zadaný | Přístup je neomezený. Nula dní přístup na neurčito nezajistí. |
| Neomezené členství dostane další počet dní | Zůstane neomezené. |
| Výslovný začátek a konec při ručním zadání nebo importu | Použijí se zadaná data. Poslední den platí do konce dne. Bez konce je členství neomezené. |

U pokynu navázaného na splátkovou fakturu rozdělí FAPI celkový počet dní
mezi splátky. Zbytek připadá na první splátku. Například 31 dní pro tři splátky
znamená 11, 10 a 10 dní. Při stornu nebo vrácení peněz ověřte přímo ve
WordPressu, zda má přístup skončit. Samotná změna dokladu ve FAPI nezaručuje
odebrání už uděleného členství.

### Ručně, ze souboru nebo ze SimpleShopu

- V **Členové → Vytvořit** zadejte nový účet. Můžete rovnou přidat členství,
  nastavit začátek a konec a zvolit odeslání e-mailu po registraci. Existující
  účet najděte v **Členové** a upravte jeho členství v detailu.
- V **Členové** vyfiltrujte potřebné uživatele a zvolte **Exportovat**. CSV obsahuje
  jeden řádek za každé dosud nevypršelé členství v existující sekci nebo úrovni.
  Zahrnuje i členství s budoucím začátkem. Uživatelé bez takového členství
  se v souboru neobjeví.
- Pro **Importovat (csv)** použijte export jako vzor.
  Sloupce jsou `email`, `first_name`, `last_name`, `level`, `registered` a `until`.
  Do `level` patří číselné ID cílové sekce nebo úrovně na daném webu. Začátek
  zadávejte například jako `2026-09-01 09:00:00`, konec jako `2026-09-30`.
  Volitelný sloupec `send_email` se zapne hodnotou `true`. Bez něj se při
  importu e-mail neposílá. Nejprve ověřte malý vzorek. Při chybě mohou být
  předchozí řádky už uložené.
- Při aktivním podporovaném pluginu SimpleShop se v **Propojení** objeví
  **Přechod SimpleShop → FAPI Member**. Na kopii webu ověřte přiřazení každé
  skupiny k existující nebo nové sekci. Nevybrané skupiny a vypršelá členství
  se přeskočí. Odlišné členství v cíli zůstane zachované. Projděte hlášení
  o konfliktech, chybějících údajích, datech a stránkách vyžadujících ruční
  nastavení. Než původní ochranu vypnete, otestujte přístup pro každou skupinu.

## Kdy se otevře další lekce

| Způsob | Co musí správce a člen udělat |
| --- | --- |
| Přímé přiřazení | Správce nebo pravidlo FAPI přidá konkrétní úroveň. Od začátku platnosti má člen přístup. |
| Po počtu dní | Nastavte počet dní od začátku členství v sekci a hodinu. Při vstupu v pondělí večer a nastavení jednoho dne v 9 hodin připadá odemčení na úterý ráno. |
| V daný den | Zvolte datum a hodinu. Volbou pro vynechání pozdějších registrací můžete odemčení omezit na členy přijaté před termínem. |
| Tlačítkem | Povolte tuto možnost u úrovně a vložte tlačítko na stránku dostupnou členům sekce. Člen musí být přihlášený a mít aktivní nadřazenou sekci. |

Časové odemčení se kontroluje při změnách členství a při načtení webu po
naplánované hodinové kontrole. Na málo navštěvovaném webu se může zpozdit.
Zkontrolujte časové pásmo WordPressu. Nově odemčená úroveň přebírá konec
platnosti sekce. Povolíte-li i tlačítko, může ho člen použít už před plánovaným
termínem. Pro pevné pořadí lekcí nechte tlačítko vypnuté.

## Přihlášení a přesměrování

1. Odkaz v členském e-mailu vede na přihlašovací stránku dané sekce nebo
   úrovně, případně na společné přihlášení. Pokud žádné nevyberete, použije se
   přihlášení WordPressu.
2. Při pokusu o otevření zamčené stránky se návštěvník dostane na stránku
   pro chybějící přístup. U přihlášeného člena a časově řízené úrovně se místo
   ní použije společná stránka pro dosud neodemčený obsah. Při více pravidlech
   rozhoduje o cíli první nalezené pravidlo. Bez cíle se otevře domovská stránka.
   Pokud je zamčená samotná domovská stránka a chybí jiný cíl, host uvidí
   přihlášení WordPressu a přihlášený uživatel bez přístupu zprávu o zamítnutí.
3. Po přihlášení má přednost zapamatovaná stránka, pokud je přímo přiřazená
   k některému z platných členství. Pak následuje jediná společná cílová
   stránka dostupných členství, případně společná nástěnka. Při více různých
   cílech bez společné nástěnky se nabídne výběr. Bez cíle se otevře web.
   Správce přechází do administrace WordPressu.

V **Členské sekce → Prvky pro web** najdete krátké kódy pro vložení na stránku.
Čísla v příkladech nahraďte ID z vlastního webu.

| Krátký kód | Co se zobrazí |
| --- | --- |
| `[fapi-member-login]` | Přihlašovací formulář s možností zapamatování a obnovy hesla. |
| `[fapi-member-user]` | Přihlašovací jméno a odhlášení, pro hosta odkaz na přihlášení. |
| `[fapi-member-user-section-expiration section="12"]` | Konec platnosti vybrané sekce nebo úrovně, neomezená platnost nebo informace o chybějícím přístupu. |
| `[fapi-member-level-unlock-date level="13"]` | U čekající časové úrovně plánovaný den. U aktivní úrovně ukazuje konec platnosti nebo neomezený přístup. Datum původního odemčení tím nezjistíte. |
| `[fapi-member-unlock-level level="13" page="42"]` | Tlačítko pro odemčení úrovně a přechod na stránku 42. Bez `page` se použije stránka úrovně po přihlášení, společná nástěnka nebo domovská stránka. |

## E-maily, statistiky a kontrola přístupu

Nový účet dostane při zapnutém odesílání jednu registrační zprávu podle
prvního zpracovaného cíle. Pro existující účet jsou šablony pro přidání
a prodloužení členství. Při více cílech najednou může přijít více zpráv.
Typ zprávy a údaje o členství se při takovém hromadném pokynu odvozují
od posledního zpracovaného členství. Pokud mají zprávy obsahovat různé údaje
pro různé kurzy, otestujte každé pravidlo samostatně.

Chybějící šablonu úrovně může zastoupit šablona sekce. Pokud chybí obě,
zpráva se neodešle. V předmětu a textu lze použít `%%SEKCE%%` pro sekci,
`%%UROVEN%%` pro úroveň, `%%DNI%%`, `%%CLENSTVI_DO%%`, `%%PRIHLASENI_ODKAZ%%`
a `%%PRIHLASOVACI_JMENO%%`. Při přidání úrovně zůstane `%%SEKCE%%` prázdné
a při přidání samotné sekce zůstane prázdné `%%UROVEN%%`.
Hodnota `%%HESLO%%` je k dispozici jen při vytvoření
účtu. Stávající člen použije své heslo nebo jeho obnovu. Zprávu předává plugin
WordPressu. Potvrzení platby od FAPI samo o sobě nepotvrzuje doručení členského
e-mailu.

V **Přehled → Statistiky** s aktivní licencí Pro najdete počty členů,
změny, aktivitu, přírůstky a odchody. Aktivita vychází z návštěv přihlášených
uživatelů s rolí člena nebo odběratele. Nedokládá dokončení lekce.

| Problém | Co zkontrolovat jako první |
| --- | --- |
| Zaplaceno, ale členství chybí | E-mail kupujícího, cílový web, produkt, událost a podmínky pravidla ve FAPI. Před opakováním ověřte, zda už přístup nevznikl. |
| Člen se přihlásí, ale stránka zůstává zamčená | Účet, začátek a konec, konkrétní úroveň, způsob odemčení a omezení nadřazeného bloku. |
| Lekci vidí příliš mnoho lidí | Přiřazení k celé sekci, další zaškrtnuté možnosti, roli správce a sdílenou mezipaměť. |
| Chybí zpráva | Existenci účtu před nákupem, volbu odesílání, správnou šablonu, odesílání pošty z WordPressu a nevyžádanou poštu příjemce. |
| Tlačítko po delší době nefunguje | Přihlaste se znovu, načtěte čerstvou stránku s tlačítkem a ověřte platnost nadřazené sekce. Nesdílejte odkaz z tlačítka mezi uživateli. |

Před vypnutím pluginu zajistěte jinou ochranu obsahu. Při deaktivaci přestane
FAPI Member omezovat přístup. Před odstraněním pluginu vytvořte úplnou zálohu.
Odinstalace odstraňuje údaje o členství a nastavení pluginu, uživatelské účty
a stránky WordPressu zůstávají. Export členů nenahrazuje zálohu webu.
