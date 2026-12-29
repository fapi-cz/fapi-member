import AlertService from './AlertService';

test('only the plugin alert and its session values are updated', () => {
    jest.useFakeTimers();
    document.body.innerHTML = `
        <div id="alert"><span id="alert-content">Another plugin</span></div>
        <div id="fapi-member-alert"><span id="fapi-member-alert-content"></span></div>
    `;
    sessionStorage.setItem('fmLastAlertMessage', 'Unrelated message');

    AlertService.rememberAlert('Saved', 'success');
    AlertService.showLastAlert();

    expect(document.getElementById('fapi-member-alert-content').textContent).toBe('Saved');
    expect(document.getElementById('alert-content').textContent).toBe('Another plugin');
    jest.runAllTimers();
    expect(sessionStorage.getItem('fapi_member_alert_message')).toBeNull();
    expect(sessionStorage.getItem('fmLastAlertMessage')).toBe('Unrelated message');
    jest.useRealTimers();
});
