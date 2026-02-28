// js/config.js

export const API_DB = 'api/api_manager.php?action=read';
export const CAT_DB = 'api/api_manager.php?action=get_categories';
export const API_STATIC = 'menu.json';
export const CAT_STATIC = 'categories.json';
export const TRACK_API = 'api/api_manager.php';
export const API_URL = 'api/api_manager.php'; // Used by admin/other endpoints

export const SUPPORTED_LANGS = ['it', 'en'];
export const FLAGS = { 'it': '🇮🇹', 'en': '🇬🇧' };

export const REVIEW_URLS = {
    google: "https://g.page/r/CSqQbIA6_lqXEBM/review",
    tripadvisor: "https://www.tripadvisor.it/UserReviewEdit-g1053765-d2485024-Savi-Conversano_Province_of_Bari_Puglia.html"
};

// Global state variables for caching fetched data
export const store = {
    globalCategoriesData: null,
    globalMenuData: null
};
