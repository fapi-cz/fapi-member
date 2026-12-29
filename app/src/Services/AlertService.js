class AlertService
{
	static alertsOpened = 0;

	static rememberAlert(message, type) {
		sessionStorage.setItem('fapi_member_alert_message', message);
		sessionStorage.setItem('fapi_member_alert_type', type);
	}

	static showLastAlert() {
		const message = sessionStorage.getItem('fapi_member_alert_message');
		if (message !== null) {
			this.showAlert(message, sessionStorage.getItem('fapi_member_alert_type'));
		}
	}

	static async showAlert(message, type = 'error') {
		let showDuration = 7;
		const alert = document.getElementById('fapi-member-alert');
		const alertContent = document.getElementById('fapi-member-alert-content');

		if (this.alertsOpened > 0) {
			this.close(alert);

			setTimeout(() => {
				this.open(alert, alertContent, message, type);
			}, 200);
		} else {
			this.open(alert, alertContent, message, type);
		}

		this.waitToClose(showDuration, alert);
	}

	static async waitToClose(showDuration, alert){
		setTimeout(() => {
			if(this.alertsOpened === 1) {
				this.close(alert);
			}

			this.alertsOpened -= 1;
		}, 1000 * showDuration);
	}

	static async close(alert) {
		alert.className = alert.className.replace('alert-visible', 'alert-hidden');

		sessionStorage.removeItem('fapi_member_alert_message');
		sessionStorage.removeItem('fapi_member_alert_type');
	}

	static async open(alert, alertContent, message, type) {
		this.alertsOpened += 1;
		alertContent.textContent = message;
		alert.className = 'alert-visible ' + type;
	}

}

export default AlertService;
