import React, {useEffect, useState} from 'react';
import PageClient from "Clients/PageClient";
import Loading from "Components/Elements/Loading";
import SubmitButton from "Components/Elements/SubmitButton";
import PageItem from "Components/Content/Levels/Levels/LevelsContent/PageItem";
import PagesFilter from "Components/Content/Levels/Levels/LevelsContent/PagesFilter";
import Paginator from "Components/Elements/Paginator";

function Pages({level}) {
  const pageClient = new PageClient();
  const [levelPageIds, setLevelPageIds] = useState(null);
  const [pages, setPages] = useState(null);
  const [paginatorPage, setPaginatorPage] = useState(1);
  const [paginatorItemsPerPage, setPaginatorItemsPerPage] = useState(25);
  const [filteredPages, setFilteredPages] = useState(null);
  const [loadPages, setLoadPages] = useState(true);

  useEffect(() => {
    setLevelPageIds(null);
    setLoadPages(true);
  }, [level.id])

  useEffect(() => {
    const reloadPages = async () => {
      await pageClient.listWithCpts().then((data) => {
        setPages(data);

        if (filteredPages === null) {
          setFilteredPages(data);
        }
      });

      await pageClient.getIdsByLevel(level.id).then((data) => {
        setLevelPageIds(data);
      });

      setLoadPages(false);
    }

    if (loadPages === true) {
      reloadPages();
    }
  }, [loadPages]);

  const handleUpdatePages = async (event) => {
    event.preventDefault();
    const form = event.target;
    const selectedCheckboxes = form.querySelectorAll('.page-selected:checked');
    const pageIds = Array.from(selectedCheckboxes, checkbox => JSON.parse(checkbox.value));

    await pageClient.updatePagesForLevel(level.id, pageIds)
    setLoadPages(true);
  }

  if (pages === null || levelPageIds === null) {
    return (<Loading/>)
  } else {
    const displayedPageIds = filteredPages.slice(
        (paginatorPage - 1) * paginatorItemsPerPage,
        paginatorPage * paginatorItemsPerPage,
    ).map(page => page.id);

    const filteredPageIds = new Set(filteredPages.map(page => page.id));
    const orderedPages = filteredPages.concat(pages.filter(page => !filteredPageIds.has(page.id)));

    const renderPage = (page) => {
      const checkboxId = `page_${typeof page.id}_${page.id}_selected`;
      return (
          <PageItem
              key={checkboxId}
              checkboxId={checkboxId}
              page={page}
              assigned={levelPageIds.includes(page.id)}
              hidden={!displayedPageIds.includes(page.id)}
          />
      );
    };

    return (
        <form className="levels-content levels-pages" onSubmit={handleUpdatePages}>
          <PagesFilter
              pages={pages}
              setFilteredPages={setFilteredPages}
              assignedPageIds={levelPageIds}
              loadPages={loadPages}
          />
          <br/>

          <table>
            <thead>
                <tr>
                    <th></th>
                    <th>Název</th>
                    <th>Url</th>
                    <th>Typ</th>
                    <th>Přiřazeno</th>
                </tr>
            </thead>
            <tbody>
                {orderedPages.map(renderPage)}
            </tbody>
          </table>
            {filteredPages.length === 0
                ? (<p style={{textAlign: 'center'}}>Nebyly nalezeny žádné výsledky</p>)
                : null
            }
          <br/>
          <Paginator
              page={paginatorPage}
              setPage={setPaginatorPage}
              itemsPerPage={paginatorItemsPerPage}
              setItemsPerPage={setPaginatorItemsPerPage}
              itemCount={filteredPages.length}
          />
          <br/>
          <SubmitButton
              text="Uložit"
              style={{position: 'sticky'}}
              show={!loadPages}
              centered={true}
              big={true}
          />
        </form>
    )
  }
}

export default Pages;
