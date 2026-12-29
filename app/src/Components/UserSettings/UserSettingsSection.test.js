import React, {act} from 'react';
import {createRoot} from 'react-dom/client';
import axios from 'axios';
import Membership from 'Models/Membership';
import UserSettingsSection from './UserSettingsSection';

jest.mock('axios', () => ({post: jest.fn()}));

test.each([
    ['days', '2022-05-04T09:00:00', '4.5.2022'],
    ['date', '', 'Datum odemčení není k dispozici.'],
    ['date', new Error('Request failed'), 'Datum odemčení se nepodařilo načíst.'],
])('finishes the %s unlock preview with %p', async (unlockType, response, preview) => {
    window.fapi_member_admin = {nonce: 'test', timeZoneOffset: 0};
    const membership = new Membership({user_id: 7, level: 10, registered: '2022-05-01T10:00:00', until: null});
    const section = {id: 10, name: 'Course', parentId: null};
    const level = {id: 11, name: 'Lesson', parentId: 10, unlockType};
    let finishRequest;
    axios.post.mockReturnValueOnce(new Promise((resolve, reject) => {
        finishRequest = () => response instanceof Error ? reject(response) : resolve({data: response});
    }));

    global.IS_REACT_ACT_ENVIRONMENT = true;
    const container = document.body.appendChild(document.createElement('div'));
    const root = createRoot(container);
    try {
        await act(async () => root.render(
            <UserSettingsSection
                section={section}
                membership={membership}
                levelItems={[{level, membership: null}]}
                userId={7}
            />,
        ));
        expect(container.querySelector('#registered-date-input-10').value).toBe('2022-05-01');
        expect(axios.post).toHaveBeenCalledTimes(1);
        expect(axios.post).toHaveBeenCalledWith(
            expect.stringContaining('/fapi/v2/memberships&action=getUnlockDate'),
            {level_id: 11, user_id: 7, registration_date: '2022-05-01'},
            expect.any(Object),
        );
        expect(container.querySelector('.user-level .loading')).not.toBeNull();
        await act(async () => finishRequest());
        expect(container.querySelector('.user-level .loading')).toBeNull();
        expect(container.querySelector('.user-settings-automatic-unlocking-overlay').textContent).toContain(preview);
    } finally {
        act(() => root.unmount());
        container.remove();
        jest.clearAllMocks();
        delete global.IS_REACT_ACT_ENVIRONMENT;
        delete window.fapi_member_admin;
    }
});
