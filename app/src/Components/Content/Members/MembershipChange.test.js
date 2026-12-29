import React from 'react';
import {renderToStaticMarkup} from 'react-dom/server';
import MembershipChange from './MembershipChange';

test('membership history displays the level name as text', () => {
    const date = {getDateCzech: () => '1. 1. 2026', getHoursAndMinutes: () => '10:00'};
    const change = {
        type: 'created',
        level: {name: '<em>Course</em>', parentId: null},
        registered: date,
        timestamp: date,
        until: null,
    };

    const markup = renderToStaticMarkup(<MembershipChange change={change} />);

    expect(markup).toContain('<strong>&lt;em&gt;Course&lt;/em&gt;</strong>');
    expect(markup).toContain('<strong>bez expirace</strong>');
});
