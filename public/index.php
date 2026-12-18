<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
Flight::set('flight.debug',true);
use App\Database;
Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});



/////////////////////////// Post /reserver



Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();   // tableau : nom du champ => valeur
    $client = trim($donnees['client'] ?? '');              // '' si le champ est absent
    $menu = $donnees['menu'];              // '' si le champ est absent
    $couverts = $donnees['couverts'] ;

        // Récupérer les dates
    $date_debut = $donnees['date_debut'];
    $date_fin = $donnees['date_fin'];
    $date_jour = $donnees['date_jour'];


    // Vérification
    $p = DateTime::createFromFormat('!Y-m-d', $date_debut);
    $validep = $p !== false && $p->format('Y-m-d') === $date_debut;

    $d = DateTime::createFromFormat('!Y-m-d', $date_fin);
    $valided = $d !== false && $d->format('Y-m-d') === $date_fin;

    $j = DateTime::createFromFormat('!Y-m-d', $date_jour);
    $validej = $j !== false && $j->format('Y-m-d') === $date_jour;


    // R1
    if (strlen($client) < 1 || strlen($client) > 40) {
        $message = "R1 : Nom du client invalide";
    }
    elseif (!ctype_digit($couverts) || (int)$couverts < 1 || (int)$couverts > 50) {
        $message = "R1 : Nombre de couverts invalide";
    }
    elseif (!in_array($menu, ['classique', 'zebu'])) {
        $message = "R1 : Menu invalide";
    }

    // R2
    else if (!$validep || !$valided || !$validej) {
        $message = "R2 : Format de date invalide";
    }
    else {
        $premier_j = new DateTime($date_debut);
        $dernier_j = new DateTime($date_fin);

        $duree = $premier_j->diff($dernier_j)->days + 1;

        if ($dernier_j < $premier_j || $duree > 5) {
            $message = "R2 : Période invalide";
        }
        else {
            $jour_actuel = new DateTime($date_jour);

            // R3
            if ($jour_actuel->diff($premier_j)->days < 2 || $premier_j < $jour_actuel) {
                $message = "R3 : Réservation trop proche";
            }
            else {
                /// ok tous de atsokoka 
                $sql = "INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $req = $pdo->prepare($sql);
                $req->execute([ $client, $menu, $couverts, $date_debut, $date_fin, 0, 'confirmee', $date_jour ]);
            }
        }
    }

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message ?? null ,
        'type' => 'succes',       
        'saisie' => [],           
        'dateJour' => '2026-03-02',
    ]);
});




Flight::route('POST /annuler/@id', function (string $id) {
    // $id vient de l'adresse : /annuler/6 donne '6'
});




// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).

Flight::start();
