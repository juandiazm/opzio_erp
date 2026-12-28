export const licenseState = {
    tabsView: {
        'nav-list-tab': false,
        'nav-create-tab': false,
        'nav-traceability-tab': false,
        'nav-update-tab': false,
    },
    licenses: [],
    licenseTags: [],
    licenseTagsLoaded: false,
    tagFilter: null,
    activeTagLicenseId: null,
    currentLicense: null,
    urlLicenseId: null,
    currentTab: null,
    dbPagination: {
        page: 1,
        per_page: 10,
        total: 0,
    },
};