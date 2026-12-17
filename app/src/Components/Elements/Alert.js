import React, {useEffect} from 'react';
import AlertService from "Services/AlertService";

function Alert() {
	useEffect(() => {
		AlertService.showLastAlert();
	}, []);

	return (
		<div id="fapi-member-alert">
			<div>
				<strong>Chyba: </strong><span id="fapi-member-alert-content"></span>
			</div>
		</div>
	);
}

export default Alert;
