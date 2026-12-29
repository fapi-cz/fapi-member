export class LicenceHelper {
	static hasFmLicence() {
		return window.fapi_member_admin.licenceActive;
	}

	static isSimpleShopToFAPIMember() {
		return window.fapi_member_admin.simpleShop !== null;
	}
}
