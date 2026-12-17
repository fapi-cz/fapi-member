import React, {act} from 'react';
import {createRoot} from 'react-dom/client';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import CreateMember from './CreateMember';

jest.mock('axios', () => ({get: jest.fn(), post: jest.fn()}));
jest.mock('Components/Content/Levels/Levels', () => () => null);
jest.mock('Styles/members.css', () => ({}), {virtual: true});
jest.mock('Styles/userSettings.css', () => ({}), {virtual: true});

test.each([true, false])('creates a membership with the registration email option set to %s', async (sendEmail) => {
    window.fapi_member_admin = {nonce: 'test', timeZoneOffset: 0};
    axios.get.mockResolvedValueOnce({data: [{id: 7, name: 'Course'}]})
        .mockResolvedValue({data: {apiToken: 'test'}});
    axios.post.mockResolvedValue({data: null});

    global.IS_REACT_ACT_ENVIRONMENT = true;
    const container = document.body.appendChild(document.createElement('div'));
    const root = createRoot(container);
    try {
        await act(async () => root.render(<CreateMember/>));
        await act(async () => userEvent.type(container.querySelector('#email'), 'member@example.test'));
        await act(async () => userEvent.type(container.querySelector('#first_name'), 'on'));
        const addLevel = container.querySelector('#add_level');
        expect(addLevel.value).toBe('on');
        expect(container.querySelector('#send_email')).toBeNull();
        await act(async () => addLevel.click());
        const emailOption = container.querySelector('#send_email');
        expect(emailOption).not.toBeNull();
        await act(async () => emailOption.click());
        if (!sendEmail) {
            await act(async () => emailOption.click());
        }
        await act(async () => addLevel.click());
        expect(container.querySelector('#send_email')).toBeNull();
        await act(async () => addLevel.click());
        expect(container.querySelector('#send_email').checked).toBe(sendEmail);
        await act(async () => container.querySelector('button').click());

        expect(axios.post).toHaveBeenCalledWith(
            expect.stringContaining('/fapi/v2/memberships&action=create'),
            expect.objectContaining({
                email: 'member@example.test',
                first_name: 'on',
                level: 7,
                add_level: true,
                send_email: sendEmail,
            }),
            expect.any(Object),
        );
    } finally {
        act(() => root.unmount());
        container.remove();
        jest.clearAllMocks();
        delete global.IS_REACT_ACT_ENVIRONMENT;
        delete window.fapi_member_admin;
    }
});
