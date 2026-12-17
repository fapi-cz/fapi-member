import React, {act} from 'react';
import {createRoot} from 'react-dom/client';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import Pages from './Pages';

jest.mock('axios', () => ({get: jest.fn(), post: jest.fn()}));
jest.mock('Images/check.svg', () => 'check.svg', {virtual: true});
jest.mock('Images/cross.svg', () => 'cross.svg', {virtual: true});
jest.mock('Images/arrow-forward.svg', () => 'arrow-forward.svg', {virtual: true});
jest.mock('Images/arrow-backward.svg', () => 'arrow-backward.svg', {virtual: true});

test.each(['', 'Post'])('saves changes to numeric page IDs and custom post types with search "%s"', async (search) => {
    window.fapi_member_admin = {nonce: 'test'};
    axios.get.mockResolvedValue({data: [
        {id: 42, title: 'Post of type cpt', type: 'cpt'},
        {id: '42', title: '42', type: 'cpt'},
        {id: 'lesson_type', title: 'Lessons', type: 'cpt'},
        {id: '123_course', title: 'Courses', type: 'cpt'},
        {id: 43, title: 'Other page', type: 'page'},
    ]});
    axios.post.mockResolvedValue({data: [43]});

    global.IS_REACT_ACT_ENVIRONMENT = true;
    const container = document.body.appendChild(document.createElement('div'));
    const root = createRoot(container);
    try {
        await act(async () => root.render(<Pages level={{id: 7}}/>));
        const labels = Array.from(container.querySelectorAll('label.clickable-option'));
        expect(new Set(labels.map(label => label.htmlFor)).size).toBe(5);
        for (const label of labels) {
            expect(document.getElementById(label.htmlFor)).toBe(label.closest('tr').querySelector('.page-selected'));
        }
        await act(async () => {
            for (const label of labels) {
                label.click();
            }
        });
        if (search) {
            await act(async () => userEvent.type(container.querySelector('#page-search'), search));
            const visibleRows = Array.from(container.querySelectorAll('tr.page-item')).filter(row => row.style.display !== 'none');
            expect(visibleRows).toHaveLength(1);
            expect(visibleRows[0].textContent).toContain('Post of type cpt');
        }
        await act(async () => {
            container.querySelector('form').dispatchEvent(new Event('submit', {bubbles: true, cancelable: true}));
        });

        expect(axios.post).toHaveBeenCalledWith(
            expect.stringContaining('/fapi/v2/pages&action=updatePagesForLevel'),
            {level_id: 7, pages: [42, '42', 'lesson_type', '123_course']},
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
