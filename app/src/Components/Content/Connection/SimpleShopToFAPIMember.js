import React, {useEffect, useState} from 'react';
import 'Styles/connection.css';
import Help from 'Components/Content/Overview/Help';
import SubmitButton from 'Components/Elements/SubmitButton';
import Loading from 'Components/Elements/Loading';
import MemberSectionClient from 'Clients/MemberSectionClient';
import MembershipClient from 'Clients/MembershipClient';
import PageClient from 'Clients/PageClient';
import AlertService from 'Services/AlertService';

const membershipResults = {
    created: 'Přeneseno',
    existing: 'Shodné členství už existuje',
    expired: 'Vypršelé členství přeskočeno',
    invalid_dates: 'Začátek nebo konec členství vyžaduje kontrolu',
    source_missing: 'Zdrojové členství se nepodařilo dohledat',
    conflict: 'Cílové členství má odlišná data a zůstalo zachováno',
};

function SimpleShopToFAPIMember() {
    const [loading, setLoading] = useState(true);
    const [sections, setSections] = useState(null);
    const [selectedSections, setSelectedSections] = useState({});
    const [ssSections, setSsSections] = useState(null);
    const [pagesGroups, setPagesGroups] = useState(null);
    const [history, setHistory] = useState([]);
    const [migrating, setMigrating] = useState(false);

    const memberSectionClient = new MemberSectionClient();
    const membershipClient = new MembershipClient();
    const pageClient = new PageClient();

    useEffect(() => {
        const fetchInitialData = async () => {
            const sourceSections = window.fapi_member_admin.simpleShop.sections;
            setSsSections(sourceSections);
            setPagesGroups(window.fapi_member_admin.simpleShop.pages);

            const updatedSections = await memberSectionClient.getAll();
            setSelectedSections(Object.fromEntries(sourceSections.map((sourceSection) => {
                const matches = updatedSections.filter((section) =>
                    section.name.localeCompare(sourceSection.name, undefined, {sensitivity: 'base'}) === 0
                );
                return [sourceSection.id, matches.length === 1 ? String(matches[0].id) : ''];
            })));
            setSections(updatedSections);
            setLoading(false);
        };

        if (loading) {
            fetchInitialData();
        }
    }, [loading]);

    const updateHistory = (message) => {
        setHistory((prevHistory) => [...prevHistory, {description: message}]);
    };

    const mapSections = async () => {
        const targets = new Map();
        for (const ssSection of ssSections) {
            const selected = selectedSections[ssSection.id];
            if (!selected) {
                updateHistory(`Sekce ${ssSection.name} (${ssSection.id}) přeskočena.`);
                continue;
            }

            let target = sections.find((section) => String(section.id) === selected);
            if (selected === 'new') {
                const response = await memberSectionClient.create(ssSection.name);
                if (!response?.success || !response.data?.id) {
                    throw new Error(`Sekci ${ssSection.name} se nepodařilo vytvořit.`);
                }
                target = response.data;
                setSections((previous) => [...previous, target]);
                setSelectedSections((previous) => ({...previous, [ssSection.id]: String(target.id)}));
            }
            if (!target) {
                throw new Error(`Cílovou sekci pro ${ssSection.name} se nepodařilo dohledat.`);
            }
            targets.set(Number(ssSection.id), target);
            updateHistory(`Sekce ${ssSection.name} (${ssSection.id}) se převádí do ${target.name} (${target.id}).`);
        }
        return targets;
    };

    const handleUserMigration = async (targets) => {
        let needsReview = 0;
        for (const ssSection of ssSections) {
            const target = targets.get(Number(ssSection.id));
            if (!target) {
                continue;
            }

            for (const user of ssSection.users) {
                const response = await membershipClient.importSimpleShopMembership(ssSection.id, user.id, target.id);
                const status = response?.status;
                if (!Object.prototype.hasOwnProperty.call(membershipResults, status)) {
                    throw new Error(`Převod členství ${user.email} v sekci ${target.name} se nepodařilo potvrdit.`);
                }
                if (['invalid_dates', 'source_missing', 'conflict'].includes(status)) {
                    needsReview++;
                }
                updateHistory(`${membershipResults[status]} – ${user.email}, ${target.name} (${target.id}).`);
            }
        }
        return needsReview;
    };

    const handlePageMigration = async (targets) => {
        let needsReview = 0;
        const assignments = new Map();
        for (const page of pagesGroups) {
            const pageTargets = page.groups.map((groupId) => targets.get(Number(groupId))).filter(Boolean);
            if (pageTargets.length === 0) {
                continue;
            }
            if (page.requiresReview) {
                needsReview++;
                updateHistory(`Ochranu obsahu ${page.name} (${page.id}) nastavte ručně a ověřte na kopii webu.`);
                continue;
            }

            for (const target of pageTargets) {
                if (!assignments.has(target.id)) {
                    assignments.set(target.id, {name: target.name, pageIds: new Set()});
                }
                assignments.get(target.id).pageIds.add(page.id);
            }
        }
        for (const [levelId, {name, pageIds}] of assignments) {
            const response = await pageClient.addPagesToLevel(levelId, [...pageIds]);
            if (!response?.success) {
                throw new Error(`Přiřazení obsahu v sekci ${name} se nepodařilo potvrdit.`);
            }
            updateHistory(`Přiřazeno ${pageIds.size} položek obsahu do sekce ${name} (${levelId}).`);
        }
        return needsReview;
    };

    const handleStartMigration = async () => {
        AlertService.rememberAlert('Migrace spuštěná', 'success');
        setMigrating(true);
        setHistory([{description: 'Začátek migrace! Tuto stránku nezavírejte dokud migrace neskončí.'}]);

        try {
            const targets = await mapSections();
            const membersToReview = await handleUserMigration(targets);
            const pagesToReview = await handlePageMigration(targets);
            if (membersToReview + pagesToReview > 0) {
                updateHistory(`Před přepnutím vyřešte členství (${membersToReview}) a obsah (${pagesToReview}) označené ke kontrole.`);
            } else {
                updateHistory('Převod vybraných sekcí a obsahu dokončen.');
            }
            updateHistory('Před přepnutím ověřte přihlášení a ochranu obsahu na kopii webu po deaktivaci SimpleShopu.');
        } catch (error) {
            updateHistory('Převod se zastavil. Zkontrolujte poslední krok a přiřazení cílových sekcí před opakováním.');
            if (error instanceof Error) {
                updateHistory(error.message);
            }
        } finally {
            setMigrating(false);
        }
    };

    if (sections === null) {
        return <Loading/>;
    }

    return (
        <div className="content-connection">
            <div>
                <h2>Přechod ze SimpleShop pluginu na FAPI Member</h2>

                <h3>Jak migrace funguje:</h3>
                <ol>
                    <li>Vytvoří nové členské sekce na základě stávajících nastavení v SimpleShopu.</li>
                    <li>Přiřadí uživatele do odpovídajících členských sekcí ve FAPI Member.</li>
                    <li>Přiřadí chráněné veřejné stránky, příspěvky a podporované typy obsahu.</li>
                </ol>
                <p>Stačí vybrat odpovídající členskou sekci FAPI Member pro každou stávající členskou sekci
                    SimpleShopu.</p>

                <h3>Doporučení před spuštěním migrace:</h3>
                <ul>
                    <li><strong>Vytvořte si zálohu webu</strong>. Pro zálohu webu lze použít známé a často používané
                        pluginy pro WordPress, jako například <em>UpdraftPlus</em>, <em>All-in-One WP
                            Migration</em> nebo <em>Duplicator</em>. Záloha umožní obnovit původní stav v případě
                        problémů.
                    </li>
                    <li><strong>Časový rámec migrace</strong> se liší v závislosti na počtu členských sekcí, uživatelů,
                        stránek a na rychlosti serveru.
                    </li>
                    <li><strong>Postupné uvolňování obsahu</strong>: Funkce automatického uvolňování obsahu zajišťuje,
                        že se členům postupně zpřístupňují další úrovně členství (např. každý den nebo podle termínu).
                        Tato funkce se však nepřenáší a je třeba ji znovu nastavit v FAPI Member.
                    </li>
                    <li>Pro otestování migrace si vytvořte testovacího uživatele s členským účtem (např. na e-mailovou
                        adresu, která není administrátorská) a přiřaďte jej k několika členským sekcím SimpleShopu. Po
                        migraci tímto účtem ověřte, zda se dostane ke správným stránkám.
                    </li>
                </ul>

                <h3>Migrace probíhá následovně:</h3>
                <ol>
                    <li>Vytvoření nových členských sekcí na základě nastavení v SimpleShopu.</li>
                    <li>Přiřazení uživatelů do nových členských sekcí.</li>
                    <li>Přiřazení stránek do příslušných členských sekcí.</li>
                </ol>

                <h3>Důležité kroky po migraci:</h3>
                <ul>
                    <li><strong>Nastavení prodeje a přihlašovacích stránek</strong>: Doporučujeme převést prodej ze
                        SimpleShopu na FAPI, zkontrolovat a nastavit přihlašovací stránky, nástěnky a e-maily, které se
                        odesílají jednotlivým zákazníkům.
                    </li>
                    <li><strong>Přihlašovací údaje uživatelů zůstávají stejné</strong>. Uživatelé budou mít stále
                        možnost přihlásit se pod svým stávajícím uživatelským jménem a heslem.
                    </li>
                    <li><strong>Nastavení e-mailů a dalších funkcí</strong>: Obsahy e-mailů a další specifická nastavení
                        je potřeba znovu nastavit přímo v pluginu FAPI Member, protože tyto údaje se při migraci
                        nepřenášejí.
                    </li>

                    <li><strong>Deaktivujte plugin SimpleShop</strong>: Po úspěšné migraci můžete deaktivovat plugin
                        SimpleShop. Doporučujeme jej ihned nemazat, ale nechat jej vypnutý a sledovat, zda vše funguje
                        správně. Pokud by se něco nepovedlo, můžete plugin znovu aktivovat a zkontrolovat, co je potřeba
                        upravit.
                    </li>
                </ul>

                <h3>Jak poznáte, že migrace proběhla úspěšně?</h3>
                <p>Na kopii webu vyřešte označené záznamy, doplňte ochranu bloků a přesměrování a ověřte přístupy členů
                    i anonymních návštěvníků po deaktivaci SimpleShopu.</p>

                <h3>Kompatibilita a verze WordPressu:</h3>
                <p>Migrace sama o sobě není závislá na verzi WordPressu. Plugin FAPI Member však podporuje verzi
                    WordPress <em>Requires at least: 5.9</em>, <em>Tested up to: 6.4</em>, <em>Requires PHP: 8.1</em>.
                </p>

                <p><strong>Poznámka:</strong> Délka migrace se může lišit podle počtu uživatelů a stránek. Během migrace
                    mohou nastat krátkodobé problémy s přihlašováním do členských sekcí.</p>

                <div className="vertical-divider"/>
                <br/>
                <h3>Nastavení migrace SimpleShop -> FAPI Member</h3>

                <table>
                    <thead>
                    <tr>
                        <th>Členská sekce SimpleShop</th>
                        <th>Členská sekce FAPI Member</th>
                    </tr>
                    </thead>
                    <tbody>
                    {ssSections.map((ssSection) => (
                        <tr key={ssSection.id}>
                            <td>{ssSection.name}</td>
                            <td>
                                <select
                                    id={'ss-' + ssSection.id}
                                    value={selectedSections[ssSection.id] ?? ''}
                                    disabled={migrating}
                                    onChange={(event) => {
                                        const value = event.target.value;
                                        setSelectedSections((previous) => ({...previous, [ssSection.id]: value}));
                                    }}
                                >
                                    <option value="">-- Žádná sekce --</option>
                                    <option value="new">Vytvořit novou sekci podle SimpleShop pluginu</option>
                                    {sections.map((section) => (
                                        <option key={section.id} value={section.id}>
                                            {section.name}
                                        </option>
                                    ))}
                                </select>
                            </td>
                        </tr>
                    ))}
                    </tbody>
                </table>
                <br/>
                <SubmitButton text="Spustit migraci" show={!migrating} centered={true} big={true}
                              onClick={handleStartMigration}/>
                {history.length > 0 && (
                    <div>
                        <br/>
                        <div className="vertical-divider"/>
                        <h3>Průběh migrace</h3>
                        <ol>
                            {history.map((item, index) => (
                                <li key={index}>{item.description}</li>
                            ))}
                        </ol>
                    </div>
                )}
            </div>
            <Help/>
        </div>
    );
}

export default SimpleShopToFAPIMember;
