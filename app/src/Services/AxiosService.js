import {RequestMethodType} from "Enums/RequestMethodType";
import AlertService from "Services/AlertService";

const axios = require("axios");

class AxiosService {

	config = {
		headers: {
			'Content-Type': 'application/json',
		},
		withCredentials: true,
	};

	getConfig()
	{
		return {
			...this.config,
			headers: {
				...this.config.headers,
				'X-WP-Nonce': window.fapi_member_admin.nonce,
			},
		};
	}

	async sendRequest(endpoint, method, data)
	{
		var url = window.location.href.split('wp-admin')[0] + '?rest_route=/fapi/v2/' + endpoint;

		switch (method) {
			case RequestMethodType.GET:
				return await this.getRequest(url);
			case RequestMethodType.POST:
				return await this.postRequest(url, data);
		}

	}

	async getRequest(url)
	{
		var responseData = null;

		await axios.get(url, this.getConfig())
		.then(response => {
			responseData = response.data;
			this.handleAlert(response?.data?.data?.alert);
		  })
		  .catch(error => {
			this.handleAlert(error.response?.data?.data?.alert);
			throw error;
		  });

		return responseData === '' ? null : responseData;
	}

	async postRequest(url, data)
	{
		var responseData = null;

		await axios.post(url, data, this.getConfig())
		  .then(response => {
			responseData = response.data;
			this.handleAlert(response?.data?.data?.alert);

		  })
		  .catch(error => {
			this.handleAlert(error.response?.data?.data?.alert);
			throw error;
		  });


		return responseData === '' ? null : responseData;
	}

	handleAlert(alert) {
		if (alert?.type === 'error' || alert?.type === 'success' || alert?.type === 'warning') {
			AlertService.rememberAlert(alert.message, alert.type);
			AlertService.showAlert(alert.message, alert.type);
		}
	}

}

export default AxiosService;
