# À corriger (hors design)

> Corrigé le 2026-12-12 : les trois actions ci-dessous exigent désormais POST et un jeton.

## Sécurité : protection CSRF manquante sur des actions de devis

Constaté le 12/12/2026 à la lecture de `src/Controller/QuoteController.php`. Non corrigé.

| Route | Méthode | Effet | Problème |
|---|---|---|---|
| `app_quote_status` `/quote/{id}/status/{status}` (ligne 1009) | GET accepté | Change le statut (rejet, etc.) | Aucun jeton. Un lien piégé ouvert par un admin connecté suffit. |
| `app_quote_process` `/quote/{id}/process` (ligne 1248) | GET accepté | Passe le devis « en cours » | Même problème. |
| `app_quote_convert` `/quote/{id}/convert` (ligne 1282) | POST | Convertit en commande | Aucun jeton vérifié ni envoyé. Risque plus faible si le cookie de session est en `SameSite=Lax`. |

### Correction attendue

1. Ajouter `methods: ['POST']` sur `app_quote_status` et `app_quote_process`.
2. Vérifier un jeton avec `isCsrfTokenValid()` sur les trois routes (même principe que `app_quote_change_status`).
3. Remplacer les liens par des formulaires POST avec `_token` dans les templates (`templates/quote/dashboard.html.twig`, `templates/quote/view.html.twig` et tout autre appel à ces routes).
4. Vérifier qu'aucun e-mail ne pointe vers ces URL en GET.
