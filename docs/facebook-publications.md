# Publications Facebook sur l'accueil

Écran admin : `/admin/facebook`. Les publications importées sont masquées par défaut ;
l'accueil montre les 6 plus récentes parmi celles affichées.

## Mise en service

1. Créer la table (inutile si la base l'a déjà) :
   `php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261213150000' --up`.
2. Sur https://developers.facebook.com/apps, créer une application (type Business)
   avec un compte administrateur de la page.
3. Dans l'Explorateur de l'API Graph, choisir l'application, demander les permissions
   `pages_show_list` et `pages_read_engagement`, puis générer un jeton utilisateur.
4. Échanger ce jeton contre un jeton longue durée (outil « Access Token Debugger »,
   bouton « Extend Access Token »).
5. Avec le jeton longue durée, appeler `GET /me/accounts` : reprendre `id` et
   `access_token` de la page Duo Import MDG.
6. Sur le serveur, dans `.env.local` (jamais dans Git) :

       FACEBOOK_PAGE_ID=...
       FACEBOOK_PAGE_TOKEN=...

7. Vider le cache, puis cliquer sur « Synchroniser » ou lancer `php bin/console app:facebook:sync`.

## Synchronisation automatique (facultatif)

    0 * * * * cd /chemin/du/site && php bin/console app:facebook:sync

## Jeton refusé

`Cannot parse access token` : la valeur n'est pas un jeton. Un jeton de page commence par
`EAA` et compte bien plus de 100 caractères. La clé secrète de l'application (32 caractères)
et son identifiant ne conviennent pas.

Le jeton de page peut être invalidé (changement de mot de passe, retrait du rôle
administrateur, révocation de l'application). L'écran admin affiche alors l'erreur
renvoyée par Facebook : refaire les étapes 3 à 6.
