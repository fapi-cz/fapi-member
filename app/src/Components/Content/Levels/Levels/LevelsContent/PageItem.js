import React from 'react';
import Checkbox from "Components/Elements/Checkbox";
import check from 'Images/check.svg';
import cross from 'Images/cross.svg';

function PageItem({page, checkboxId, assigned, hidden}) {
    const typeLabels = {
        post: 'Příspěvek',
        page: 'Stránka',
        cpt: 'CPT',
    };

    return (
        <tr
           className="page-item"
           style={{display: hidden ? 'none' : 'table-row'}}
        >
            <td>
                <Checkbox
                    id={checkboxId}
                    value={JSON.stringify(page.id)}
                    className='page-selected'
                    checked={assigned}
                />
            </td>
            <td>
                <label
                    className="clickable-option"
                    htmlFor={checkboxId}
                >
                    {page.title}
                </label>
            </td>
            <td>
                {(page.url
                    ? <a href={window.location.origin + page.url}>{page.url}</a>
                    : ''
                )}
            </td>
            <td>
                {typeLabels[page.type]}
            </td>
            <td>
                <img src={assigned ? check : cross}/>
            </td>
        </tr>
    )
}

export default PageItem;
