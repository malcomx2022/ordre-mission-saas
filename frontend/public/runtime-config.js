// Configuration runtime — éditable APRÈS déploiement, sans recompiler.
// Renseignez l'URL de l'API (sans slash final). En développement, laissez "" :
// l'application utilisera alors VITE_API_URL (ou http://localhost:8000).
//
// Exemple en production : apiUrl: "https://api.votre-domaine.tld"
window.__APP_CONFIG__ = {
  apiUrl: ""
};
