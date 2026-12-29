import React, {act} from 'react';
import {createRoot} from 'react-dom/client';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import MembershipKeys from './MembershipKeys';

jest.mock('axios', () => ({get: jest.fn(), post: jest.fn()}));
jest.mock('Styles/connection.css', () => ({}), {virtual: true});

test('shows a key once and revokes only the selected connection', async () => {
    window.fapi_member_admin = {nonce: 'test'};
    global.IS_REACT_ACT_ENVIRONMENT = true;
    const fapi = {id: 'first', name: 'FAPI', suffix: '1234'};
    const make = {id: 'second', name: 'Make', suffix: '5678'};
    const secret = 'fm_only_shown_once_5678';
    axios.get.mockResolvedValueOnce({data: [fapi]});
    axios.post.mockResolvedValueOnce({data: {keys: [fapi, make], key: secret}})
        .mockResolvedValueOnce({data: [fapi]});
    const confirm = jest.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
    const container = document.body.appendChild(document.createElement('div'));
    const root = createRoot(container);
    try {
        await act(async () => root.render(<MembershipKeys/>));
        expect(container.querySelector('.fm-key-warning').textContent).toContain('starší než 2.4.2');
        expect(container.querySelector('.fm-key-warning').textContent).toContain('ponechte ho beze změny');
        expect(container.querySelector('.fm-key-warning').textContent).toContain('FAPI Member 2.4 a vyšší');
        expect(container.querySelector('.fm-key-warning').textContent).toContain('upravte stávající propojení');
        await act(async () => userEvent.type(container.querySelector('#fm-key-name'), 'Make'));
        await act(async () => container.querySelector('button[type="submit"]').click());
        expect(axios.post).toHaveBeenCalledWith(
            expect.stringContaining('/fapi/v2/membershipKeys&action=create'),
            {name: 'Make'},
            expect.objectContaining({headers: expect.objectContaining({'X-WP-Nonce': 'test'})}),
        );
        expect(container.querySelector('#fm-new-key').value).toBe(secret);
        expect(container.querySelector('table').textContent).not.toContain(secret);
        await act(async () => container.querySelector('.fm-key-controls button:last-child').click());
        expect(container.querySelector('#fm-new-key')).toBeNull();
        const revoke = container.querySelectorAll('.fm-key-revoke')[1];
        await act(async () => revoke.click());
        expect(axios.post).toHaveBeenCalledTimes(1);
        await act(async () => revoke.click());
        expect(axios.post).toHaveBeenLastCalledWith(
            expect.stringContaining('/fapi/v2/membershipKeys&action=revoke'),
            {id: 'second'},
            expect.any(Object),
        );
        expect(container.querySelector('tbody').textContent).toContain('FAPI');
        expect(container.querySelector('tbody').textContent).not.toContain('Make');
    } finally {
        act(() => root.unmount());
        container.remove();
        confirm.mockRestore();
        jest.clearAllMocks();
        delete global.IS_REACT_ACT_ENVIRONMENT;
        delete window.fapi_member_admin;
    }
});
