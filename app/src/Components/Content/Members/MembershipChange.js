import React from 'react';

function MembershipChange({change}) {

	const untilMessage = change.until === null ? <>- <strong>bez expirace</strong></> : <>do <strong>{change.until.getDateCzech()}</strong></>;
	const dateMessage = <>od <strong>{change.registered.getDateCzech()}</strong> {untilMessage}</>;
	const levelMessage = <>{change.level.parentId === null ? 'sekci' : 'úrovni'} <strong>{change.level.name}</strong></>;

	const message = {
		created: <>Bylo vytvořeno členství v {levelMessage} - {dateMessage}</>,
		updated: <>Bylo upraveno členství v {levelMessage} - {dateMessage}</>,
		extended: <>Členství v {levelMessage} bylo prodlouženo {untilMessage}</>,
		expired: <>Vypršelo členství v {levelMessage}</>,
		deleted: <>Bylo odstraněno členství v {levelMessage}</>,
	}

  return (
      <div className={"membership-change " + change.type}>
		<span>{message[change.type]}</span>
		<span>{change.timestamp.getDateCzech() + ' v ' + change.timestamp.getHoursAndMinutes()}</span>
      </div>
  );
}

export default MembershipChange;
