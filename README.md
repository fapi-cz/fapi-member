# FAPI Member

[Příručka pro správce členského webu](PRIRUCKA.md) popisuje přístup do sekcí,
odemykání úrovní, prodej ve FAPI, e-maily, import a řešení běžných potíží.

## Start up:
1. run `make -C .docker-fapi-member dc-up-front`   (pro macbook si doplnit do docker-compose.yml k db: platform: linux/x86_64)

2. open browser and go to page `http://localhost:8080`
3. install wordpress
4. enable FAPI Member plugin in plugin section
5. develop plugin

Poznámky
========

## Vývoj

### Původní vývoj

Plugin kód není moc pěkný, ale snažil jsem se maximálně využit Wordpressu a
nestavět vedle WP nějaké další (cizí) struktury a způsoby (autoloading, šablony...), 
které by ale pro větší projekt určitě byly potřeba.

Obzvláště nehezké jsou věci kolem reakce na callback a posílání mailů.
Uvažoval jsem nad možností to přepsat, ale zase jsem se neodvážil dělat 
abstrakce a předjímat něco, protože myslím, že maily (pravidla, počet...) se určitě 
budou měnit a ten systém s postupným plněním `$props` je nejpružnější, co mě napadl.

Taky je použita stará verze PHP - protože [WP](https://cs.wordpress.org/about/requirements/) 
zatím podporuje PHP 5.6.20

### Refactoring back-endu (2024)

Celý backend aplikace byl předělán. Až na některé vyjímky byla zachována struktura ukládaných dat,
ale celá aplikace byla předělána do OOP. Bylo zjednodušeno zasílání e-mailů, 
kdy je již pro nahrazení zástupných symbolů potřeba znát pouze stav původního členství a nového členství.

### Refactoring front-endu (2024)

Byly zahozeny php šablony a celý front-end byl předělán do reactu. Byla vytvořena nová verze API (v2),
kterou používá administrace. Ověření požadavků popisuje část [API a callback](#api-a-callback).

## Datové struktury

Členství a nastavení používají úložiště WordPressu. Pro statistiky plugin při
inicializaci zakládá chybějící tabulky `fapi_membership_changes` a `fapi_member_activity`
s prefixem webu, znakovou sadou a řazením WordPressu. Na starších instalacích
dál používá existující tabulky `fm_membership_changes` a `fm_member_activity`.
Pokud se po migraci nepodaří načíst uložený výběr tabulek, plugin pro daný
požadavek pozastaví obě statistiky. Při dalším načtení výběr ověří znovu.
Pokud se nepodaří ověřit strukturu některé tabulky, plugin pro daný požadavek
pozastaví čtení i zápis dotčené statistiky. Náhradní tabulku nezaloží a při
dalším načtení ověření zopakuje.
Pokud se výběr tabulek nepodaří uložit, plugin dál čte historii z původních
tabulek a při dalším načtení zápis zopakuje.
Členství ani historii při aktualizaci nepřepisuje.

Noví členové dostávají roli **Člen (FAPI)** (`fapi_member`). Starší účty s rolí `member` plugin
považuje za členy FAPI jen tehdy, mají-li uložené alespoň jedno členství.
Cizí role nemění.

### Členství

Členství je uloženo jako meta k uživateli pod klíčem `fapi_user_memberships`.
Struktura je následující:
~~~json
[
  {
    "level":  12, 
    "registered": "2020-01-01T20:00:01", 
    "until": null,
    "isUnlimited": true
  },
  {
      "level":  10, 
      "registered": "2020-02-01T20:00:01", 
      "until": "2020-04-01T20:00:01",
      "isUnlimited": false
  }    
]
~~~

### Historie členství

Změny členství se ukládají do `fapi_membership_changes`. Při prvním založení tabulky
plugin doplní záznamy o vzniku existujících členství podle jejich data registrace.

### Úrovně

Sekce a úrovně jsou nadřazené a podřazené položky neveřejné taxonomie `fapi_levels`.

### Nastavení úrovně

Úroveň má své stránky, nastavení emailů a ostatních stránek uloženo v 
term meta: `fapi_pages`, `fapi_email_*`, `fapi_page_*`

### Globální nastavení

Klíče voleb jsou v `src/Model/Enums/Keys/OptionKey.php`. Před prvním načtením
nastavení se starší volby včetně přístupového tokenu přesunou pod prefix
`fapi_member_`. Přechod funguje i při shodném čísle verze pluginu. Pokud existují
oba klíče, plugin ponechá hodnotu pod novým klíčem a starý klíč odstraní.
Při chybě čtení voleb plugin přenos odloží, nevygeneruje nový token a pro
daný požadavek pozastaví práci se statistikami.
Pokud zápis selže, plugin dál používá původní hodnotu a při dalším načtení
přenos zopakuje.
Plugin ověří původní tabulky statistik a naplánované odemčení i v případě,
že v databázi chybí `fapiMemberVersion`.
Při převodu naplánovaného odemčení plugin zachová původní čas. Pokud se
nepodaří naplánovat novou událost nebo odstranit původní, převod zopakuje
při dalším načtení.
Přiřazení celých typů obsahu ukládá `fapi_member_post_types` odděleně od ID stránek.

## API a callback

Příklady s `rest_route` fungují i bez přepisování adres. Adresy a formát
úspěšného předání členství zůstávají stejné. Pro vlastní integrace platí tyto změny.

- Veřejné `GET /fapi/v1/sections` vrací u sekcí `id`, `name` a `levels`. U vnořených
  úrovní zpřístupňuje jen `id` a `name`. Tyto údaje využívá výběr ve FAPI.
  `sections-simple` zůstává veřejným plochým seznamem. Názvy sekcí jsou veřejné.
- Podrobnosti úrovní včetně `page_ids` a přesměrování získá správce s
  `manage_options`. Seznam účtů a formulářů je také jen pro správce. Při použití
  přihlašovacích cookies WordPressu předejte REST nonce v hlavičce `X-WP-Nonce`.
- `/fapi/v2/sections` podporuje i stávající ověření tokenem pluginu v JSON těle.
  Tento token dává přístup i k dalším operacím správy. Uchovávejte ho na serveru.
  Odemčení úrovně členem používá přihlášení a aktuální REST nonce z krátkého kódu.
  Dříve uložené odkazy bez něj se musí nechat znovu vykreslit.

### URL pro definované sekce a úrovně
~~~
[site]/?rest_route=/fapi/v1/sections
~~~

### Callback url

~~~
[site]/?rest_route=/fapi/v1/callback&level[]=1&level[]=2&days=31
~~~
Požadavek POST používá `application/x-www-form-urlencoded`. Pro přímé předání
uživatele se posílá `email` a `token`. Oznámení faktury nebo voucheru obsahuje
`id` nebo `voucher`, `time`, `security` a od verze 2.4.1 také `member_signatures`.
Nejdřív aktualizujte odesílatele ve FAPI. Používejte akci pro přidání do FAPI
Member a adresu webu odpovídající `get_site_url()`. Obecné oznámení na URL
neobsahuje podpis členství a plugin je odmítne.

FAPI podepisuje adresu webu, údaje oznámení, celé pole `level`, případné `days`
a volbu `send_email`. Plugin přijme podpis HMAC-SHA256 platný pro některý
z připojených API klíčů a čas s odchylkou nejvýše pět minut. Ze stejného
účtu načte fakturu nebo uplatněný voucher a ověří původní `security`.
Před založením účtu s rolí Člen (FAPI) nebo prodloužením členství zabrání
opakovanému zpracování stejného přístupu. Členský účet slouží k přihlášení
do zakoupené sekce. Oznámení samo uživatele nepřihlašuje.

Test propojení `POST /fapi/v1/check-connection`
přijímá `token` ve stejném formátu. Token ani API klíč nepatří do adresy URL.
Při výjimce vrací callback HTTP 400 a `success: false`. Text výjimky se v poli
`data.description` zobrazí pouze v prostředí WordPressu `local` s platným
tokenem a zapnutým parametrem `debug`. Samotné nastavení
`fapi_member_is_development` nevypíná kontrolu podpisu.

#### Chybové kódy

Odmítnutí v kontrole oprávnění REST API vrací standardní odpověď WordPressu
s HTTP 401 nebo 403. Vlastní klienti musí počítat i s těmito kódy. Chyby při
zpracování callbacku nadále vracejí HTTP 400, například v těchto případech.

- Nepodařilo se načíst invoice/voucher z API
- Voucher status není `applied`
- Nelze najít email zákazníka v API response
- V get parametrech callbacku chybý proměnná `level`
- Některá sekce/úroveň z callbacku neexistuje ve WordPressu
- Invoice / voucher security hash nesedí
- a další

## Odinstalace pluginu

Deaktivace vypne ochranu. `uninstall.php` při odstranění pluginu maže položky
taxonomie, přiřazení celých typů obsahu, vybrané volby a metadata členství
a historie u uživatelů. Nemaže uživatelské účty, stránky ani tabulky statistik.
Přístupový token odstraní pod původním i novým klíčem. Po nové instalaci je
třeba použít nový token.
 
## Transpilace JS a CSS
 
Administrace používá `window.fapi_member_admin` předané pouze na obrazovce
pluginu a React dodaný WordPressem. PHP a `app/dist` musejí pocházet ze stejné
revize. Webpack přidává do názvů dynamicky načítaných souborů hash jejich
obsahu. Při změně obrazovky si tak prohlížeč vyžádá její novou verzi.
Workflow `.github/workflows/plugin.yml` používá Yarn 1, Node.js 22 pro
administraci a Node.js 16.20.2 pro stávající závislosti editoru bloků.
Sestaví administraci, Divi a bloky z čitelných zdrojů.
`make package` přidá zdroje a ověří, že ZIP obsahuje všechny dynamické soubory,
na které odkazuje `bundle.js`. CI ověřuje i odmítnutí kopie ZIPu, ve které
jeden takový soubor chybí. Po úspěšné
aktivaci a testech na čistém WordPressu s `WP_DEBUG` poskytne CI soubor
`fapi-member.zip` jako artefakt. Publikace do SVN je samostatný krok.

## Regresní kontroly

```sh
docker exec -w /var/www/html/wp-content/plugins/fapi-member wordpress php tests/access_logic_tests.php
docker exec -e CI=true node yarn --cwd app jest --runInBand --watch=false --modulePaths='<rootDir>/src'
docker exec node yarn --cwd app webpack configtest webpack.config.js
```

`tests/wordpress_review_tests.php` vytváří zkušební stránky, sekce a účty.
Použijte samostatnou čistou instalaci s prefixem tabulek začínajícím
`fapi_member_test_`, s `WP_DEBUG`, bez přístupu k externím službám a s aktivním
pluginem. Po aktivaci spusťte z kořene této zkušební instalace jednou přes PHP CLI

```sh
php -r 'require "wp-load.php"; require "wp-content/plugins/fapi-member/tests/wordpress_review_tests.php";'
```

Před vydáním ověřte také hotový ZIP v čistém WordPressu s Plugin Check, načtení
administrace, uložení omezení a přihlášení běžného člena v podporovaných editorech.

## Gutenberg: omezení vnořených bloků

Omezení FAPI Member na skupině nebo jiném nadřazeném bloku platí pro celý jeho
obsah. Panel vnořeného bloku na toto omezení upozorňuje; jeho ovládací prvky
upravují pouze vlastní nastavení vybraného bloku. Volba „bez dalšího omezení“
proto neruší omezení nadřazeného bloku.

Regresní testy panelu a sestavení Gutenberg rozšíření:
```
docker exec node sh -c 'yarn --cwd multiple-blocks test:unit --runInBand --watch=false'
docker exec node sh -c 'yarn --cwd multiple-blocks build'
```

## Divi

`make divi-build` používá webpack a Babel z administrace. Závislosti připraví
`yarn --cwd app install --frozen-lockfile`. Divi 4 registruje rozšíření
`fapi-member-divi` a vlastní typ pole `fapi_member_multi_select`. Divi 5
načítá nastavení z `window.fapi_member_divi5`. Atributy `fm-action-field`
a `fm-level-field` jsou součástí dříve uložených stránek. Jejich názvy
zůstávají stejné při úpravách v Divi 4 i při načítání pro převod do Divi 5.

## Testovací akce

Pokud ve `wp_options` nastavíte klíč `fapi_member_is_development` na hodnotu `1`, pak se
v menu pluginu objeví červená možnost Testovací akce, která umožní spustit obsah souboru `templates/test.php`,
to je možné využít při vývoji na testování např. zakládání uživatelů, posílání mailů atd.

# Překlady

Test funkčnosti CLI:
Musí přejít do složky s docker-compose.yml

    docker compose run --rm wpcli core version

1. Vygeneruje POT file. Tedy seznam všech překladových řetezců.
```
docker compose run --rm -e WP_CLI_PHP_ARGS='-d memory_limit=768M' wpcli \
    i18n make-pot \
        wp-content/plugins/fapi-member \
        wp-content/plugins/fapi-member/languages/fapi-member.pot \
        --domain=fapi-member \
        --exclude="node_modules,build,dist,vendor,*.min.js,assets/js/vendor,wp-build,wp-svn,wp-build-test"
```

2. Pokud již máš existující .po soubory a chceš je pouze aktualizovat (zachovat původní překlady a doplnit nové řetězce):
```
for lang in cs_CZ en_US es_ES sk_SK hr_HR hu_HU de_DE vi_VN pl_PL ro_RO ru_RU it_IT pt_PT fr_FR zh_CN sl_SI; do
  msgmerge --update --no-fuzzy-matching --backup=none fapi-member-$lang.po fapi-member.pot
done
```

3. BUILD překladů, vygenerování MO souborů, které se v produkci používají pro překlady
```
for lang in *.po; do
  msgfmt $lang -o "${lang%.po}.mo"
done
```

4. Vygeneruje JSON soubory pro React/JS překlady. Nejdřív smaže všechny existující JSON soubory a pak vygeneruje nové.
```    
rm -f languages/*.json
cd .docker-fapi-member
docker compose run --rm -w /var/www/html/wp-content/plugins/fapi-member wpcli \
    i18n make-json languages --no-purge
```

# Build a nasazení na WP

Pro opakovanou kontrolu po vydání 2.4.0 připravte verzi 2.4.1.
Pokud WordPress.org vyžádá opravené vydání, použijte novou verzi v hlavičce
pluginu, konstantě, `Stable tag`, changelogu i balíčku. V SVN aktualizujte
`trunk` a vytvořte nový tag. Původní tag ponechte beze změn.

## POUZE POKUD VÍŠ CO DĚLÁŠ
Koukni na: https://youtu.be/ypv-TVbMtcs
1. Prvně si udělat rebase s origin/master - poté pokračuj viz níže
2. Připravit deploy `make prepare-deploy version=x.x.x` (Pokud nemám nainstalované svn, tak první `brew install subversion`)
3. zkontrolovat verzi v souborech
    1. zkontrolovat `fapi-member.php`' - všude kde je uvedena verze
    2. zkontrolovat`readme.txt` - všude kde je uvedena verze a napsat changelog
4. Případně otestovat aplikační build na živém webu
   1. Po `prepare-deploy` se vytvoří složka `wp-build-test` se zipem produkčního buildu aplikace
   2. Nahrát soubor na živou verzi WordPressu a otestovat, jestli vše funguje
5. Otevřít složku wp-svn `cd wp-svn`
6. Dát do stavu track `svn add --force * --auto-props --parents --depth infinity -q`
7. Po kontrole `svn status` a `svn diff --summarize` odeslat změny přes `svn ci -m 'Popis aktualizace' --username fapi`.
8. Následně vše commitnout do Githubu!!!
