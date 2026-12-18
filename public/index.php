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

//// fonction 

function verifierR3($dateDuJour, $dateDebut) {
    $date_Jour  = new DateTime($dateDuJour);
    $date_Debut = new DateTime($dateDebut);

    $diff = $date_Jour->diff($date_Debut);

    if ($diff->invert === 1 || $diff->days < 2) {
        return "R3 : Erreur dans la saisie de date.";
    }

    return null;
}

function verifierR4($pdo, $debut, $fin, $couverts) {
    $jour = new DateTime($debut);
    $fin  = new DateTime($fin);

    $req = $pdo->prepare(
        "SELECT SUM(couverts) FROM reservations
         WHERE statut = 'confirmee'
         AND date_debut <= ?
         AND date_fin >= ?"
    );

    while ($jour <= $fin) {
        $date = $jour->format('Y-m-d');

        $req->execute([$date, $date]);
        $total = (int) $req->fetchColumn();

        if ($total + $couverts > 120) {
            return "R4 : Capacité dépassée.";
        }

        $jour->modify('+1 day');
    }

    return null;
}


function calculerMontant(PDO $pdo, string $menu, int $couverts, string $dateDebut, string $dateFin, string $dateJour): int
{
    $stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = ?');
    $stmt->execute([$menu]);
    $prixUnitaire = (int) $stmt->fetchColumn();

    $debut = new DateTime($dateDebut);
    $fin   = new DateTime($dateFin);
    $jour  = new DateTime($dateJour);

    $nbJours = $debut->diff($fin)->days + 1;
    $repas   = $couverts * $nbJours;

    // R5 : base + majoration express (écart 2 à 4 jours)
    $montant = $repas * $prixUnitaire;
    $ecart   = (int) $jour->diff($debut)->format('%r%a');
    if ($ecart >= 2 && $ecart <= 4) {
        $montant = intdiv($montant * 110, 100);
    }

    // R6 : remise grand groupe (repas >= 100)
    if ($repas >= 100) {
        $montant = intdiv($montant * 90, 100);
    }

    // R7 : arrondi à la centaine d'Ariary supérieure
    return (int) (ceil($montant / 100) * 100);
}

/////////////////////////// Post /reserver

Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();

    $client = trim($donnees['client'] ?? '');
    $menu = $donnees['menu'] ?? '';
    $couverts = $donnees['couverts'] ?? '';

    $date_debut = $donnees['date_debut'] ?? '';
    $date_fin = $donnees['date_fin'] ?? '';
    $date_jour = $donnees['date_jour'] ?? '';

    $p = DateTime::createFromFormat('!Y-m-d', $date_debut);
    $validep = $p !== false && $p->format('Y-m-d') === $date_debut;

    $d = DateTime::createFromFormat('!Y-m-d', $date_fin);
    $valided = $d !== false && $d->format('Y-m-d') === $date_fin;

    $j = DateTime::createFromFormat('!Y-m-d', $date_jour);
    $validej = $j !== false && $j->format('Y-m-d') === $date_jour;

    $type = 'erreur';
    $message = null;

    // R1 : verifier les informations
    if (strlen($client) < 1 || strlen($client) > 40) {
        $message = "R1 : Nom du client invalide";
    } elseif (!ctype_digit((string) $couverts) || (int) $couverts < 1 || (int) $couverts > 50) {
        $message = "R1 : Nombre de couverts invalide";
    } elseif (!in_array($menu, ['classique', 'zebu'], true)) {
        $message = "R1 : Menu invalide";
    } elseif (!$validep || !$valided || !$validej || $date_fin < $date_debut) {
        $message = "R2 : Dates invalides";
    } else {

        // R3 : verifier le delai
        $erreurR3 = verifierR3($date_jour, $date_debut);

        if ($erreurR3 !== null) {
            $message = $erreurR3;
        } else {

            // R4 : verifier la capacite
            $erreurR4 = verifierR4($pdo, $date_debut, $date_fin, (int) $couverts);

            if ($erreurR4 !== null) {
                $message = $erreurR4;
            } else {

                // B1 : verifier les reservations du meme client
                $erreurB1 = verifierB1($pdo, $client, $date_debut, $date_fin);

                if ($erreurB1 !== null) {
                    $message = $erreurB1;
                } else {

                    // R5, R6 et R7 : calculer le montant
                    $montant = calculerMontant($pdo, $menu, (int) $couverts, $date_debut, $date_fin, $date_jour);

                    // Enregistrer la reservation
                    $sql = "INSERT INTO reservations
                    (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

                    $req = $pdo->prepare($sql);
                    $req->execute([
                        $client,
                        $menu,
                        (int) $couverts,
                        $date_debut,
                        $date_fin,
                        $montant,
                        'confirmee',
                        $date_jour
                    ]);

                    $message = "Réservation enregistrée — montant " . number_format($montant, 0, '', ' ') . " Ar.";
                    $type = 'succes';
                }
            }
        }
    }

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => $donnees,
        'dateJour' => $validej ? $date_jour : '2026-03-02',
    ]);
});




Flight::route('POST /annuler/@id', function ($id) {

    $pdo = Database::connexion();


    /// maka donne 
    $donnees = Flight::request()->data->getData();
    $date_jour = $donnees['date_jour'] ?? '';

    $j = DateTime::createFromFormat('!Y-m-d', $date_jour);
    $validej = $j !== false && $j->format('Y-m-d') === $date_jour;

    //// invalide
    if (!$validej) {
        $message = "R8 : Date du jour invalide";
        $type = "erreur";
    }
    else {

        // Recure les invalides 
        $sql = "SELECT * FROM reservations WHERE id = ?";
        $req = $pdo->prepare($sql);
        $req->execute([$id]);
        $reservation = $req->fetch(PDO::FETCH_ASSOC);

        // Verifier si c est deja ao 
        if (!$reservation) {
            $message = "R8 : Réservation inconnue";
            $type = "erreur";
        }
        // Verifier si elle est deja 
        elseif ($reservation['statut'] == 'annulee') {
            $message = "R8 : Réservation déjà annulée";
            $type = "erreur";
        }
        else {
            // Calculer l'écart entre les deux dates
            $aujourdhui = new DateTime($date_jour);
            $debut = new DateTime($reservation['date_debut']);

            $ecart = (int) $aujourdhui->diff($debut)->format('%r%a');
            // R8 : réservation déjà commencée
            if ($ecart < 0) {
                $message = "R8 : Réservation déjà commencée";
                $type = "erreur";
            }
            else {
                // Calculer le pourcentage de remboursement
                if ($ecart >= 7) {
                    $pourcentage = 100;
                }
                elseif ($ecart >= 3) {
                    $pourcentage = 50;
                }
                else {
                    $pourcentage = 0;
                }

                // Calculer du vola remboursema 
                $remboursement = (int) ($reservation['montant'] * $pourcentage / 100);

                // Annuler la réservation
                $sql = "UPDATE reservations SET statut = ?, date_annulation = ?, remboursement = ? WHERE id = ?";

                $req = $pdo->prepare($sql);
                $req->execute(['annulee', $date_jour, $remboursement, $id]);

                $message = "Réservation annulée. Remboursement : " . number_format($remboursement, 0, ',', ' ') . " Ar (" . $pourcentage . "%)";
                $type = "succes";
            }
        }
    }
    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => [],
        'dateJour' => $validej ? $date_jour : '2026-03-02'
    ]);
});

function verifierB1($pdo, $client, $debut, $fin) {

    $sql = "SELECT COUNT(*) FROM reservations
            WHERE LOWER(TRIM(client)) = LOWER(TRIM(?))
            AND statut = 'confirmee'
            AND date_debut <= ?
            AND date_fin >= ?";

    $req = $pdo->prepare($sql);
    $req->execute([$client, $fin, $debut]);

    if ($req->fetchColumn() > 0) {
        return "B1 : Ce client a deja une reservation sur cette periode.";
    }

    return null;
}



// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).

Flight::start();
