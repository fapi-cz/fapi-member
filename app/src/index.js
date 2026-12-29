import React from 'react';
import Settings from './Components/Settings';

document.addEventListener( 'DOMContentLoaded', function() {
    var settingsContainer = document.getElementById( 'fapi-member-settings' );
    if( typeof settingsContainer !== 'undefined' && settingsContainer !== null ) {
        const {createRoot, render} = window.wp.element;
        if (createRoot) {
            createRoot(settingsContainer).render(<Settings />);
        } else {
            render(<Settings />, settingsContainer);
        }
    }
})
