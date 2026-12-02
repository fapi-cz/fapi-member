import AxiosService from 'Services/AxiosService';

export default class Client {
	axiosService;
	namespace;

	constructor (namespace) {
		this.axiosService = new AxiosService();
		this.namespace = namespace;
	}

	async sendRequest(action, method, data = []) {
        document.body.style.cursor = 'wait';
		const actionQuery = action === null ? '' : '&action=' + action;
		try {
			return await this.axiosService.sendRequest(this.namespace + actionQuery, method, data);
		} finally {
			document.body.style.cursor = 'default';
		}
	}
}
