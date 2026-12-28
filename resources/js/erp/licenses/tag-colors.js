const licenseTagChartColors = ['#512A80', '#17684A', '#8C5310', '#245D91', '#9B3949'];

export function getLicenseTagTone(tagId){
    const id = Number(tagId);
    if(!Number.isFinite(id)) return 0;
    return ((id % licenseTagChartColors.length) + licenseTagChartColors.length) % licenseTagChartColors.length;
}

export function getLicenseTagChartColor(tagId){
    if(tagId === null || tagId === undefined || tagId === 'untagged') return '#8A8494';
    return licenseTagChartColors[getLicenseTagTone(tagId)];
}
