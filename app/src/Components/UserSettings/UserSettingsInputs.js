import React, {useEffect, useState} from 'react';
import DateTimeHelper from "Helpers/DateTimeHelper";
import Checkbox from "Components/Elements/Checkbox";
import MembershipClient from "Clients/MembershipClient";
import Loading from "Components/Elements/Loading";

function UserSettingsInputs({level, membership, userId, checked, sectionRegistrationDate = null, setSectionRegistrationDate = () => {}}) {
	const today = DateTimeHelper.getCurrentDateTime();
	const [showUntilInput, setShowUntilInput] = useState((membership?.until?.getDate() ?? null) !== null)
	const [unlockPreview, setUnlockPreview] = useState(null);
	const canPreviewUnlock = level.parentId !== null
		&& level.unlockType !== 'disallow'
		&& level.unlockType !== null
		&& userId !== null;

	useEffect(() => {
		if (!canPreviewUnlock) {
			return;
		}

		let active = true;
		setUnlockPreview(null);
		const membershipClient = new MembershipClient();
		membershipClient.getUnlockDate(level.id, userId, sectionRegistrationDate).then(
			date => {
				if (active) {
					setUnlockPreview(date
						? 'Úroveň bude odemčena ' + date.getDateCzech() + ' v ' + date.getHoursAndMinutes()
						: 'Datum odemčení není k dispozici.');
				}
			},
			() => {
				if (active) {
					setUnlockPreview('Datum odemčení se nepodařilo načíst.');
				}
			},
		);

		return () => {active = false;};
	}, [canPreviewUnlock, level.id, userId, sectionRegistrationDate]);

	if (!checked) {
		if (!canPreviewUnlock) {
			return null;
		}

		if (unlockPreview === null) {
			return <Loading/>;
		}

		return (
			<div className='user-inputs'>
				<div className='user-settings-automatic-unlocking-overlay'>
					{unlockPreview}
				</div>
			</div>
		);
	}

	return (
		<div className='user-inputs'>
			<div className='user-input-container'>
				<label htmlFor={'registered-date-input-' + level.id}>Datum Registrace</label>
				<input
					className='fm-input registered-date-input'
					id={'registered-date-input-' + level.id}
					type='date'
					defaultValue={membership?.registered?.getDate() ?? today.getDate()}
					onChange={(e) => {if (level.parentId === null) {
						setSectionRegistrationDate(e.target.value);
					}}}
				/>
			</div>
			<div className='user-input-container'>
				<label htmlFor={'registered-time-input-' + level.id}>Čas Registrace</label>
				<input
					className='fm-input registered-time-input'
					id={'registered-time-input-' + level.id}
					type='time'
					step='60'
					defaultValue={membership?.registered?.getTime() ?? today.getTime()}
				/>
			</div>
			<div
				className='user-input-container'
			>
				<label htmlFor={'until-date-input-' + level.id}>Datum Expirace</label>
				{showUntilInput
					? (
						<input
							className='fm-input intil-date-input'
							id={'until-date-input-' + level.id}
							type='date'
							defaultValue={membership?.until?.getDate()}
							onBlur={(e) => (setShowUntilInput(e.target.value !== ''))}
							autoFocus={true}
						/>
					) : (
						<div className='is-unlimited'>
							<Checkbox
								id={'is-unlimited-input-' + level.id}
								small={true}
								onClick={() => {setShowUntilInput(!showUntilInput)}}
								checked={!showUntilInput}
							/>
							<label
								className='clickable-option'
								htmlFor={'is-unlimited-input-' + level.id}
							>
								Bez expirace
							</label>
						</div>
					)
				}
			</div>
		</div>
	);
}

export default UserSettingsInputs;
