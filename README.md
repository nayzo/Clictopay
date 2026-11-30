<p align="center"><img src="logos/clic.jpg" alt="ClicToPay" height="59"></p>

# ClicToPay pour PrestaShop

[![CI](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml/badge.svg)](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml)
[![Version](https://img.shields.io/github/v/release/nayzo/Clictopay?label=version)](https://github.com/nayzo/Clictopay/releases)
![PrestaShop 1.7.8 | 8 | 9](https://img.shields.io/badge/PrestaShop-1.7.8%20%7C%208%20%7C%209-dc237e)
[![Licence](https://img.shields.io/badge/licence-BSD-blue)](LICENSE)

🇫🇷 Français · 🇬🇧 [English version](README.en.md)

Module de paiement en ligne par carte bancaire pour **PrestaShop**, avec **ClicToPay** de [Monétique Tunisie](https://monetiquetunisie.com) (SMT).

Le client paie sur la page sécurisée de ClicToPay. Le module vérifie ensuite le paiement auprès de ClicToPay avant de valider la commande.

> [!IMPORTANT]
> **Ce module n'a pas encore été testé sur la vraie passerelle ClicToPay**, car aucun compte marchand de test n'était disponible. Il a été testé sur PrestaShop 1.7.8, 8 et 9 avec une passerelle simulée. Avant la mise en production, testez le paiement et la récupération d'un paiement avec votre compte de test ClicToPay.

## Fonctionnalités

- Compatible **PrestaShop 1.7.8, 8 et 9**
- Paiement en **TND, EUR et USD**, cartes locales et internationales (selon votre contrat)
- Mode **Test** et mode **Production**
- Commande validée **uniquement** après confirmation du paiement par ClicToPay
- Récupération automatique des paiements quand le client ne revient pas sur la boutique
- Interface en **français** et en **anglais**, multiboutique
- Gratuit et open source

## Avant de commencer

- Un **contrat ClicToPay** avec votre banque, et vos identifiants marchands **API REST** (un pour le test, un pour la production)
- Une boutique en **HTTPS**

## Installation

1. Téléchargez **`clictopay.zip`** depuis la [dernière version](https://github.com/nayzo/Clictopay/releases/latest).
2. Dans le back-office PrestaShop, ouvrez **Modules > Gestionnaire de modules**.
3. Cliquez sur **Installer un module** et choisissez `clictopay.zip`.
4. Cliquez sur **Configurer**.

## Configuration

Remplissez le formulaire, puis cliquez sur **Enregistrer** :

| Champ | Exemple |
|---|---|
| Environnement | `Test` pour commencer |
| Identifiant marchand | `0000123456` (fourni par ClicToPay) |
| Mot de passe marchand | `••••••••` (fourni par ClicToPay) |
| Langue de la page de paiement | `Français` |
| Devises autorisées | `TND` |
| Statut de commande payée | `Paiement accepté` |

Cliquez ensuite sur **Tester la connexion enregistrée** : le module vérifie vos identifiants, sans aucun débit.

> Pour le TND, réglez la devise sur **3 décimales** dans **International > Localisation > Devises**.

## Récupération des paiements (cron)

Si un client paie puis ferme la page avant de revenir sur la boutique, le module retrouve ce paiement et crée la commande. Programmez cette vérification toutes les 5 minutes. L'**URL du cron** et le **jeton du cron** sont affichés dans la section **Rapprochement** de la configuration.

**PrestaShop 8 et 9** (recommandé, sans jeton), avec l'utilisateur de la boutique :

```sh
*/5 * * * * cd /chemin/vers/prestashop && php bin/console clictopay:reconcile
```

**PrestaShop 1.7.8** : enregistrez le jeton dans un fichier privé, en dehors du dossier web. Ne le mettez jamais dans une URL ni directement dans la commande.

1. Créez le fichier `/home/boutique/clictopay-header.txt` avec cette seule ligne :

   ```text
   X-Clictopay-Token: VOTRE_JETON
   ```

2. Limitez sa lecture à l'utilisateur du cron :

   ```sh
   chmod 600 /home/boutique/clictopay-header.txt
   ```

3. Ajoutez la tâche cron, avec l'**URL du cron** affichée dans le module :

   ```sh
   */5 * * * * curl --fail --silent --show-error --max-time 75 --header @/home/boutique/clictopay-header.txt --data 'hours=24&limit=2' 'https://www.votre-boutique.tn/module/clictopay/cron'
   ```

Surveillez les erreurs du cron : elles peuvent signaler un paiement à vérifier.

## Passer en production

1. En mode **Test**, faites une commande complète.
2. Faites un autre paiement de test, fermez la page avant le retour sur la boutique, puis vérifiez que le cron crée bien la commande.
3. Vérifiez qu'il ne reste aucun paiement en attente, puis passez l'environnement en **Production** et saisissez vos identifiants de production.
4. Cliquez sur **Tester la connexion enregistrée**, puis faites un premier vrai paiement de faible montant.

Aucune URL n'est à déclarer chez ClicToPay : le module transmet lui-même les adresses de retour à chaque paiement.

## Questions fréquentes

**ClicToPay n'apparaît pas au moment de payer.**
Vérifiez que la boutique est en HTTPS, que les identifiants sont enregistrés et que la devise du panier fait partie des devises autorisées.

**Un client a payé mais je ne vois pas la commande.**
Attendez le prochain passage du cron. Si le panier a été modifié entre le paiement et la vérification, le module ne crée pas la commande automatiquement : vérifiez le paiement dans votre espace marchand ClicToPay. Sur une commande existante, le bouton de vérification affiche le statut ClicToPay.

**Je viens de la version 1.x.**
N'utilisez plus la 1.x, qui contenait une faille de sécurité. Pour passer à la version 2 :

1. Vérifiez vos anciens paiements : la mise à jour **supprime l'ancienne table des transactions** (vos commandes sont conservées).
2. Sauvegardez la base de données et les fichiers, puis désactivez l'ancien module.
3. Faites d'abord la mise à jour sur une **boutique de préproduction** : installez le nouveau `clictopay.zip` et lancez la mise à jour du module.
4. Vérifiez que `controllers/front/smtcontrol.php` et `payment.php` ont disparu du dossier du module, puis videz le cache de PrestaShop et de PHP.
5. Saisissez vos identifiants API REST et testez un paiement avant de faire la même chose sur votre boutique.

## Auteur

**Ala Eddine Khefifi** · [alakfpro@gmail.com](mailto:alakfpro@gmail.com) · [GitHub](https://github.com/nayzo) · [LinkedIn](https://www.linkedin.com/in/alaeddinekhefifi/)

Licence [BSD](LICENSE). Vos retours sont les bienvenus dans les [issues](https://github.com/nayzo/Clictopay/issues).
