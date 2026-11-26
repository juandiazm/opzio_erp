const observedBodies = new WeakSet();

function getHeaderLabels(table){
    const headerRows = table.tHead ? table.tHead.rows : [];
    const headerRow = headerRows.length ? headerRows[headerRows.length - 1] : null;

    if(!headerRow) return [];

    return Array.from(headerRow.cells).map(function(cell){
        return (cell.dataset.label || cell.textContent || '').replace(/\s+/g, ' ').trim();
    });
}

function labelTableRows(table){
    const labels = getHeaderLabels(table);
    if(!labels.length) return;

    Array.from(table.tBodies).forEach(function(body){
        Array.from(body.rows).forEach(function(row){
            let columnIndex = 0;

            Array.from(row.cells).forEach(function(cell){
                if(cell.colSpan === 1 && labels[columnIndex] && !cell.dataset.label){
                    cell.dataset.label = labels[columnIndex];
                }

                columnIndex += cell.colSpan;
            });
        });
    });
}

function observeTable(table){
    labelTableRows(table);

    Array.from(table.tBodies).forEach(function(body){
        if(observedBodies.has(body)) return;

        observedBodies.add(body);
        new MutationObserver(function(){
            labelTableRows(table);
        }).observe(body, {childList: true});
    });
}

function collectTables(node, tables){
    if(!(node instanceof Element)) return;

    if(node.matches('table.erp-data-table')) tables.add(node);

    const containingTable = node.closest('table.erp-data-table');
    if(containingTable) tables.add(containingTable);

    node.querySelectorAll('table.erp-data-table').forEach(function(table){
        tables.add(table);
    });
}

function initializeResponsiveTables(){
    document.querySelectorAll('table.erp-data-table').forEach(observeTable);

    const tableDiscoveryObserver = new MutationObserver(function(records){
        const tables = new Set();

        records.forEach(function(record){
            collectTables(record.target, tables);
            record.addedNodes.forEach(function(node){
                collectTables(node, tables);
            });
        });

        tables.forEach(observeTable);
    });

    tableDiscoveryObserver.observe(document.body, {childList: true, subtree: true});
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', initializeResponsiveTables, {once: true});
}else{
    initializeResponsiveTables();
}
