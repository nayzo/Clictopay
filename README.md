[![CI](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml/badge.svg)](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml)
[![Dernière version](https://img.shields.io/github/v/release/nayzo/Clictopay?include_prereleases&label=version)](https://github.com/nayzo/Clictopay/releases)
[![Licence](https://img.shields.io/badge/licence-BSD-blue)](LICENSE)
![PrestaShop 1.7.8 | 8 | 9](https://img.shields.io/badge/PrestaShop-1.7.8%20%7C%208%20%7C%209-dc237e)

# ClicToPay pour PrestaShop

🇫🇷 Français · 🇬🇧 [English version](README.en.md)

<img src="logos/clic.jpg" alt="ClicToPay" height="59">

Acceptez les paiements par carte via Monétique Tunisie (SMT). Le client saisit sa carte sur la page sécurisée hébergée par ClicToPay. Le module vérifie le paiement directement auprès de la passerelle REST avant de créer une commande payée.

ClicToPay 2.0 apporte des réglages par boutique, la prise en charge du TND, de l'EUR et de l'USD, une interface en français et en anglais, une vérification du statut depuis la commande, et un rapprochement planifié pour les clients qui ferment la page de paiement sans revenir sur la boutique. Voir le [journal des modifications](CHANGELOG.md).

> **Validation :** le contrat avec la passerelle est testé avec des réponses simulées, et le module est testé dans de vraies installations PrestaShop. Aucun compte marchand de test n'était disponible : le fonctionnement sur la passerelle réelle reste à confirmer. Faites un paiement de test et un rapprochement de retour manqué avec votre propre compte de test avant la mise en production. Les retours (anonymisés) sont les bienvenus. Ne partagez jamais d'identifiants, de jetons, de données de carte ni de réponses brutes de la passerelle.

## Installation

1. Téléchargez **`clictopay.zip`** depuis une [version 2.x](https://github.com/nayzo/Clictopay/releases). N'utilisez pas l'archive des sources générée automatiquement par GitHub.
2. Dans **Modules > Gestionnaire de modules**, cliquez sur **Installer un module** et sélectionnez le ZIP. Le module embarque son autoloader de production : Composer n'est pas nécessaire sur la boutique.
3. Activez le HTTPS sur la boutique et utilisez la version de PHP prise en charge par votre version de PrestaShop. Le module a besoin des extensions PHP cURL, JSON et OpenSSL, et d'un serveur MySQL ou MariaDB qui prend en charge `GET_LOCK()` sur la connexion principale.

## Configuration

1. Ouvrez **ClicToPay > Configurer**. En multiboutique, sélectionnez une seule boutique et configurez chaque boutique séparément.
2. Choisissez **Test** et saisissez l'identifiant et le mot de passe marchand REST fournis par SMT. Les identifiants de production sont différents. Enregistrez d'abord, puis utilisez **Tester la connexion enregistrée**. Ce test interroge une commande inexistante : il ne débite aucune carte et n'ouvre aucune session de paiement. Une réponse non reconnue de la passerelle n'est pas concluante.
3. Choisissez la langue de la page de paiement, les devises autorisées et le statut des commandes payées. Activez les devises, pays, transporteurs et groupes de clients correspondants dans les préférences de paiement natives de PrestaShop. Vérifiez que les devises sont activées sur votre compte marchand SMT. Utilisez la bonne précision décimale dans PrestaShop, en particulier trois décimales pour le TND. Seuls les statuts marqués à la fois « payé » et « considéré comme validé » peuvent être choisis.
4. Testez la commande et le rapprochement en mode Test avant de passer au compte de production. Traitez les tentatives en cours avant de changer d'identifiant marchand ou d'environnement. Un mot de passe laissé vide conserve le mot de passe enregistré si vous modifiez le même compte.
5. N'activez le journal de debug facultatif que pour un diagnostic. Il enregistre des événements internes et des identifiants locaux de boutique et de tentative dans les journaux PrestaShop, sans identifiants, jetons, données de carte, réponses de la passerelle ni exceptions brutes.

| Devise | Code ISO numérique | Unités mineures |
| --- | --- | --- |
| TND | 788 | 1 TND = 1000 millimes |
| EUR | 978 | 1 EUR = 100 centimes |
| USD | 840 | 1 USD = 100 cents |

## Rapprochement

Lancez la tâche toutes les quelques minutes. Les tentatives sont vérifiées de la plus anciennement vérifiée à la plus récente, dans la fenêtre de temps choisie. Un code de sortie `1` (CLI) ou un HTTP `503` signale une erreur de consultation ou un paiement à examiner. Surveillez ces résultats et dimensionnez le lot selon votre volume.

**PrestaShop 8 et 9 :** depuis la racine de la boutique, avec l'utilisateur de la boutique :

```sh
php bin/console clictopay:reconcile --hours=24 --limit=50
php bin/console clictopay:reconcile --shop=2 --hours=48 --limit=100
```

Utilisez de 1 à 168 heures et de 1 à 200 tentatives par boutique. Si la commande n'apparaît pas après l'installation, videz le cache applicatif de PrestaShop et réessayez.

**PrestaShop 1.7.8, 8 et 9 :** copiez l'URL de cron et le jeton propres à la boutique depuis la page de configuration. Utilisez une requête HTTPS POST avec un en-tête `X-Clictopay-Token`, jamais un paramètre d'URL. Gardez l'en-tête dans un fichier lisible uniquement par l'utilisateur du cron (mode `600`), contenant une seule ligne `X-Clictopay-Token: <jeton du back-office>` :

```sh
curl --fail --silent --show-error --max-time 75 \
  --header @/chemin/vers/clictopay-header.txt \
  --data 'hours=24&limit=2' 'https://boutique.example/module/clictopay/cron'
```

Remplacez l'URL par celle affichée dans le back-office. Les lots HTTP sont limités à 5 tentatives : augmentez la fréquence ou le budget de requêtes du serveur si les délais d'attente de la passerelle s'accumulent. Aucun webhook n'est nécessaire. Sauvegardez en lieu sûr votre `_COOKIE_KEY_` PrestaShop : le changer invalide les signatures de retour et de cron en cours, ainsi que les mots de passe marchands enregistrés.

## Vérification des paiements

- Le retour du navigateur est lié à une tentative signée, à la boutique, au panier et au client. L'identifiant de commande de la passerelle et toutes les décisions de paiement viennent de l'appel serveur à `getOrderStatusExtended.do`, jamais du navigateur. Le panier en cours dans le cookie n'a pas besoin d'être l'ancien panier quand le client rouvre le lien : le panier d'origine signé doit seulement appartenir encore à ce client et à cette boutique.
- L'intégration utilise le paiement BPC en une phase : `0` enregistrée, non payée ; `1` pré-autorisée ; `2` autorisée, payée ; `3` annulée ; `4` remboursée ; `5` authentification en cours ; `6` refusée. Seul le statut `2`, avec le montant, la devise et le numéro de commande attendus, peut créer une commande. Le panier doit encore correspondre à la tentative.
- Les identifiants marchands sont envoyés en POST, encodés en formulaire, vers des adresses HTTPS fixes, avec vérification du certificat et sans redirection HTTP. Le formulaire hébergé doit être sur l'hôte de la passerelle configurée. Le module ne collecte ni ne stocke aucune donnée de carte. Les mots de passe sont chiffrés au repos avec une clé dérivée du secret PrestaShop de la boutique.
- La commande, les retours du navigateur, les vérifications manuelles et le cron partagent un verrou en base par boutique et par panier. Une paire commande et paiement existante est réutilisée lors d'une reprise. Les tentatives annulées ou refusées peuvent être relancées ; les tentatives incertaines sont conservées pour analyse plutôt que d'ouvrir un nouveau paiement ClicToPay sur le même panier. Le bouton sur une commande existante vérifie le statut auprès de la passerelle ; il ne capture pas, ne rembourse pas et ne change pas l'état de la commande.

## Mise à jour depuis la 1.x

N'utilisez pas la 1.x en production : elle reposait sur un ancien retour serveur qui pouvait valider des commandes non payées. Traitez séparément les anciens paiements, sauvegardez la base de données et désactivez l'ancien module. Mettez d'abord PrestaShop à jour si nécessaire. Remplacez les fichiers de l'ancien module par la version 2.x sur une boutique de préproduction, puis lancez la mise à jour du module dans le gestionnaire de modules. Vérifiez que les six anciens points d'entrée PHP ont disparu des fichiers déployés et videz les caches de PrestaShop et de PHP avant de réactiver le paiement.

La mise à jour supprime les anciens points d'entrée, même quand le ZIP est décompressé par-dessus l'ancien module. Elle retire l'ancien hook et l'ancienne table des transactions ; les anciens réglages ne sont pas réutilisables avec l'API REST. Les commandes PrestaShop existantes sont conservées. Après la mise à jour, configurez de nouveaux identifiants REST pour chaque boutique. Désinstaller la 2.x supprime ses réglages et l'historique des tentatives : faites un rapprochement des paiements en attente et sauvegardez la table avant.

## FAQ

**ClicToPay n'apparaît pas au moment du paiement.** Vérifiez le HTTPS de la boutique, le client et ses adresses, un total de panier positif, les identifiants enregistrés et le statut de commande payée, ainsi que les deux jeux de restrictions de paiement.

**Le client a payé mais il n'y a pas de commande.** Lancez le rapprochement. S'il signale un paiement à examiner, comparez la tentative de paiement et le portail marchand avant de demander au client de réessayer ou de rembourser en dehors de PrestaShop. Le module ne crée pas automatiquement la commande si le panier, les informations de paiement ou le compte marchand ne correspondent plus. Évitez d'encaisser un autre paiement par un autre moyen tant que le premier n'est pas résolu.

**Une tentative reste bloquée après l'enregistrement.** Si l'enregistrement a expiré ou a renvoyé un formulaire inutilisable, le module n'a peut-être pas d'identifiant de commande de la passerelle et ne peut pas interroger cette tentative automatiquement. Recherchez le `order_number` de la tentative dans le portail marchand. Après avoir confirmé qu'elle ne peut pas être payée, utilisez un nouveau panier si un nouveau paiement est nécessaire. Pour les tentatives anciennes qui ont un identifiant de passerelle, utilisez si possible une fenêtre de rapprochement plus longue. Le module ne fait pas expirer les tentatives incertaines et ne les rembourse pas automatiquement.

**Que faut-il confirmer avec SMT ?** Les codes de statut et d'erreur, les champs obligatoires, les devises activées, le domaine exact du formulaire hébergé et le comportement du retour navigateur pour votre compte. Ce module vise le paiement en une phase ; il ne gère ni la capture séparée, ni les paiements partiels, ni le déclenchement de remboursements.

## Développement

Lancez `composer update` puis `vendor/bin/phpunit` avec PHP 8.1 ou plus. PHPStan vérifie la logique de paiement autonome à son niveau maximal. Utilisez `bash tests/e2e/run.sh` avec Docker Compose, Python 3, `zip` et `unzip` pour lancer les tests d'intégration sur les images officielles de PrestaShop et MySQL 8. Construisez l'archive installable avec `bash scripts/package.sh`. Aucun identifiant marchand n'est nécessaire pour les tests.

## Auteur

**Ala Eddine Khefifi** <[alakfpro@gmail.com](mailto:alakfpro@gmail.com)> · [GitHub](https://github.com/nayzo) · [LinkedIn](https://www.linkedin.com/in/alaeddinekhefifi/)

Publié sous les [conditions BSD](LICENSE) du dépôt.
