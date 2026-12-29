import React, {useEffect, useState} from 'react';
import Client from 'Clients/Client';
import {RequestMethodType} from 'Enums/RequestMethodType';
import 'Styles/connection.css';

const client = new Client('membershipKeys');

export default function MembershipKeys() {
    const [keys, setKeys] = useState([]);
    const [name, setName] = useState('');
    const [created, setCreated] = useState(null);
    const [busy, setBusy] = useState(true);
    const [message, setMessage] = useState('');

    useEffect(() => {
        client.sendRequest('list', RequestMethodType.GET)
            .then(setKeys)
            .catch(() => setMessage('Klíče se nepodařilo načíst. Obnovte stránku.'))
            .finally(() => setBusy(false));
    }, []);

    const createKey = async (event) => {
        event.preventDefault();
        if (busy || created || !name.trim()) return;
        setBusy(true);
        setMessage('');
        try {
            const result = await client.sendRequest('create', RequestMethodType.POST, {name: name.trim()});
            setKeys(result.keys);
            setCreated(result.key);
            setName('');
        } catch {
            setMessage('Klíč se nepodařilo vytvořit. Zkontrolujte název a zkuste to znovu.');
        } finally {
            setBusy(false);
        }
    };

    const copyKey = async () => {
        try {
            await navigator.clipboard.writeText(created);
            setMessage('Klíč je ve schránce. Uložte ho v prodejním systému.');
        } catch {
            setMessage('Označte a zkopírujte klíč ručně.');
        }
    };

    const revokeKey = async (key) => {
        if (busy || !window.confirm(`Zrušit klíč „${key.name}“? Toto propojení přestane přidávat a prodlužovat členství.`)) return;
        setBusy(true);
        try {
            setKeys(await client.sendRequest('revoke', RequestMethodType.POST, {id: key.id}));
            setMessage('Klíč byl zrušen.');
        } catch {
            setMessage('Klíč se nepodařilo zrušit. Zkuste to znovu.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <section className="fm-membership-keys">
            <div className="fm-key-warning">
                <strong>Při aktualizaci z verze starší než 2.4.2 znovu propojte web s FAPI</strong>
                <p>Pokud už používáte API klíč FAPI Member z verze 2.4.2, ponechte ho beze změny. Bez uloženého klíče se z bezpečnostních důvodů členství po zaplacení automaticky nezaloží ani neprodlouží. Stávající přístupy zůstanou platné.</p>
                <ol>
                    <li>Vytvořte níže klíč pro FAPI a hned ho zkopírujte.</li>
                    <li>Ve FAPI otevřete <strong>Nastavení → Propojení aplikací → FAPI Member</strong> a upravte stávající propojení tohoto webu.</li>
                    <li>Zvolte <strong>FAPI Member 2.4 a vyšší</strong>, vložte klíč a klikněte na <strong>Uložit</strong>. K verzi 2.3 se pak už v tomto propojení nelze vrátit.</li>
                </ol>
                <p>Pro Make a každou další službu vytvořte samostatný klíč.</p>
                {created ? (
                    <div className="fm-key-controls">
                        <label htmlFor="fm-new-key">Nový API klíč</label>
                        <input id="fm-new-key" readOnly value={created} onFocus={event => event.target.select()} autoComplete="off"/>
                        <button type="button" onClick={copyKey}>Kopírovat klíč</button>
                        <button type="button" onClick={() => {setCreated(null); setMessage('');}}>Mám uloženo</button>
                    </div>
                ) : (
                    <form className="fm-key-controls" onSubmit={createKey}>
                        <label htmlFor="fm-key-name">Název propojení</label>
                        <input id="fm-key-name" value={name} onChange={event => setName(event.target.value)}
                               maxLength={40} placeholder="Např. vlastní e-shop" required/>
                        <button type="submit" disabled={busy || !name.trim()}>Vytvořit klíč</button>
                    </form>
                )}
                Klíč se zobrazí jen jednou. Hned po vytvoření ho zkopírujte do vybrané služby.
                <div role="status">{message}</div>
            </div>
            <h3>API klíče FAPI Member</h3>
            {keys.length > 0 && (
                <table>
                    <thead><tr><th>Název propojení</th><th>Konec klíče</th><th>Akce</th></tr></thead>
                    <tbody>
                    {keys.map(key => (
                        <tr key={key.id}>
                            <td>{key.name}</td>
                            <td>••••••••••••{key.suffix}</td>
                            <td><button className="fm-key-revoke" type="button" disabled={busy || !!created}
                                        onClick={() => revokeKey(key)}>Zrušit klíč</button></td>
                        </tr>
                    ))}
                    </tbody>
                </table>
            )}
            <p>Ve FAPI vložte klíč do Nastavení → Propojení aplikací → FAPI Member.
                V Make nebo vlastní aplikaci posílejte s každou objednávkou také jedinečné ID události (event_id).</p>
        </section>
    );
}
