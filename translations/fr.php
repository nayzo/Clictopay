<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

global $_MODULE;
if (!is_array($_MODULE)) {
    $_MODULE = [];
}

foreach ([
    'clictopay' => [
        'Accept hosted card payments with ClicToPay.' => 'Acceptez les paiements par carte sur la page sécurisée ClicToPay.',
        'Uninstalling deletes ClicToPay settings and transaction history. Continue?' => 'La désinstallation supprime les réglages et l’historique des transactions ClicToPay. Continuer ?',
        'Pay by card with ClicToPay' => 'Payer par carte avec ClicToPay',
        'You do not have permission to configure ClicToPay.' => 'Vous n’avez pas l’autorisation de configurer ClicToPay.',
        'Select a single shop to manage its ClicToPay settings.' => 'Sélectionnez une seule boutique pour gérer ses réglages ClicToPay.',
        'You do not have access to this shop.' => 'Vous n’avez pas accès à cette boutique.',
        'Invalid security token. Reload the page and try again.' => 'Jeton de sécurité invalide. Rechargez la page et réessayez.',
        'Check the settings. Enter a password when configuring or changing the merchant account or environment.' => 'Vérifiez les réglages. Saisissez un mot de passe lors de la configuration ou d’un changement de compte marchand ou d’environnement.',
        'Unsupported currency.' => 'Devise non prise en charge.',
        'ClicToPay settings could not be saved.' => 'Impossible d’enregistrer les réglages ClicToPay.',
        'ClicToPay settings saved.' => 'Réglages ClicToPay enregistrés.',
        'ClicToPay denied access. Check the saved credentials and environment.' => 'ClicToPay a refusé l’accès. Vérifiez les identifiants enregistrés et l’environnement.',
        'ClicToPay reported that the test order does not exist. No charge was attempted.' => 'ClicToPay indique que la commande de test n’existe pas. Aucun débit n’a été tenté.',
        'ClicToPay responded, but the saved credentials could not be verified.' => 'ClicToPay a répondu, mais les identifiants enregistrés n’ont pas pu être vérifiés.',
        'Connection test failed. Check the saved settings and server connectivity.' => 'Le test de connexion a échoué. Vérifiez les réglages enregistrés et la connexion du serveur.',
        'You do not have permission to verify this payment.' => 'Vous n’avez pas l’autorisation de vérifier ce paiement.',
        'The gateway payment status could not be verified.' => 'Impossible de vérifier le statut du paiement auprès de la passerelle.',
        'The gateway payment details do not match this transaction.' => 'Les données fournies par la passerelle ne correspondent pas à cette transaction.',
        'Your payment is not yet confirmed. If your bank shows a charge, do not pay again.' => 'Votre paiement n’est pas encore confirmé. Si votre banque indique un débit, ne payez pas à nouveau.',
        'Your payment was declined. You can try again.' => 'Votre paiement a été refusé. Vous pouvez réessayer.',
        'Your payment was cancelled. You can try again.' => 'Votre paiement a été annulé. Vous pouvez réessayer.',
        'The gateway reports that this payment was refunded.' => 'La passerelle indique que ce paiement a été remboursé.',
        'This payment link is invalid or does not belong to your current session.' => 'Ce lien de paiement est invalide ou ne correspond pas à votre session.',
        'This payment requires verification. Contact the shop before paying again.' => 'Ce paiement nécessite une vérification. Contactez la boutique avant de payer à nouveau.',
        'ClicToPay is temporarily unavailable. If you already attempted payment, check with the shop before paying again.' => 'ClicToPay est temporairement indisponible. Si vous avez déjà tenté de payer, contactez la boutique avant de réessayer.',
        'Registered, unpaid' => 'Enregistré, non payé',
        'Pre-authorized' => 'Préautorisé',
        'Authorized and paid' => 'Autorisé et payé',
        'Cancelled' => 'Annulé',
        'Refunded' => 'Remboursé',
        'Cardholder authentication in progress' => 'Authentification du titulaire de la carte en cours',
        'Declined' => 'Refusé',
        'Unknown gateway status' => 'Statut inconnu de la passerelle',
    ],
    'settings' => [
        'Environment' => 'Environnement', 'Test' => 'Test', 'Production' => 'Production',
        'Merchant login' => 'Identifiant marchand', 'Merchant password' => 'Mot de passe marchand',
        'Leave blank to keep the saved password.' => 'Laissez ce champ vide pour conserver le mot de passe enregistré.',
        'Payment page language' => 'Langue de la page de paiement', 'French' => 'Français', 'English' => 'Anglais',
        'Allowed currencies' => 'Devises autorisées',
        'Also enable these currencies in the PrestaShop payment preferences.' => 'Activez également ces devises dans les préférences de paiement PrestaShop.',
        'Paid order status' => 'Statut de commande payée', 'Debug log' => 'Journal de débogage',
        'Save' => 'Enregistrer', 'Test saved connection' => 'Tester la connexion enregistrée',
        'Reconciliation' => 'Rapprochement',
        'Send an HTTPS POST to the URL below with the X-Clictopay-Token header. Keep the token private.' => 'Envoyez une requête HTTPS POST à l’URL ci-dessous avec l’en-tête X-Clictopay-Token. Gardez le jeton confidentiel.',
        'Cron URL' => 'URL du cron', 'Cron token' => 'Jeton du cron', 'Show token' => 'Afficher le jeton',
    ],
    'admin-order' => [
        'Payment attempt' => 'Tentative de paiement', 'Last gateway status' => 'Dernier statut de la passerelle',
        'Last status check attempt (UTC)' => 'Dernière tentative de vérification (UTC)',
        'Verify gateway status' => 'Vérifier le statut du paiement',
    ],
    'confirmation' => ['Your ClicToPay payment was confirmed.' => 'Votre paiement ClicToPay a été confirmé.'],
    'order-back' => ['Back to order' => 'Retour à la commande'],
] as $source => $strings) {
    foreach ($strings as $original => $translation) {
        $_MODULE['<{clictopay}prestashop>'.$source.'_'.md5($original)] = $translation;
    }
}
