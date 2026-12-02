<?php

namespace App\Tests\Reservation;

use App\Entity\Reservation;
use App\Entity\User;
use App\Entity\Voiture;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Shared fixtures for the reservation regression suite.
 *
 * Database isolation: the suite runs against main's isolated test database
 * (phpunit.dist.xml forces DATABASE_URL to sqlite:///var/test_security.db,
 * and config/packages/doctrine.yaml's when@test URL may resolve it to
 * var/test.db instead; both are isolated files under var/). This branch
 * originally forced its own var/test_reservations.db because it was cut
 * before those fixes reached main. bootWithFixtures() below re-asserts on
 * every run that the connection points at a var/test*.db file and never at
 * var/data.db, so the suite fails loudly before touching any real data.
 */
abstract class ReservationTestCase extends WebTestCase
{
    protected function bootWithFixtures(): KernelBrowser
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $this->assertIsolatedDatabase($em);

        $em->createQuery('DELETE FROM '.Reservation::class)->execute();
        $em->createQuery('DELETE FROM '.User::class)->execute();
        $em->createQuery('DELETE FROM '.Voiture::class)->execute();

        return $client;
    }

    private function assertIsolatedDatabase(EntityManagerInterface $em): void
    {
        $params = $em->getConnection()->getParams();
        $path = str_replace('\\', '/', $params['path'] ?? $params['url'] ?? '');

        // Path-based, like SecurityTestCase on main: the suite now shares
        // main's isolated test database (phpunit.dist.xml or the when@test
        // Doctrine URL), so the guard accepts any var/test*.db file and
        // still refuses the real development database explicitly.
        self::assertMatchesRegularExpression(
            '#/var/test[^/]*\.db$#',
            $path,
            'Refusing to run: the test suite is not connected to an isolated '
            .'var/test*.db file (resolved to "'.$path.'"). This must never '
            .'resolve to var/data.db.',
        );
        self::assertStringNotContainsString(
            '/data.db',
            $path,
            'Refusing to run: resolved to the real development database ("'.$path.'").',
        );
    }

    protected function makeUser(EntityManagerInterface $em, string $username, string $password, string $role = 'ROLE_USER'): User
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setUsername($username);
        $user->setNom('Test '.$username);
        $user->setEmail($username.'@example.test');
        $user->setRole($role);
        $user->setPassword($hasher->hashPassword($user, $password));

        $em->persist($user);
        $em->flush();

        return $user;
    }

    protected function makeVoiture(EntityManagerInterface $em, bool $disponible = true, float $prixParJour = 50.0): Voiture
    {
        $voiture = new Voiture();
        $voiture->setMarque('Test');
        $voiture->setModele('Model');
        $voiture->setPrixParJour($prixParJour);
        $voiture->setDisponible($disponible);

        $em->persist($voiture);
        $em->flush();

        return $voiture;
    }

    /**
     * Bypasses the form entirely - used for fixtures only. Mirrors what
     * ReservationController::new() does, including marking the car
     * unavailable, so tests that need an *existing* reservation start from
     * a state the real controller could have produced.
     */
    protected function makeReservation(
        EntityManagerInterface $em,
        User $client,
        Voiture $voiture,
        ?\DateTime $dateDebut = null,
        ?\DateTime $dateFin = null,
        string $statut = 'pending',
    ): Reservation {
        $dateDebut ??= new \DateTime('+1 day');
        $dateFin ??= new \DateTime('+3 days');

        $days = $dateFin->diff($dateDebut)->days + 1;

        $reservation = new Reservation();
        $reservation->setClient($client);
        $reservation->setVoiture($voiture);
        $reservation->setDateDebut($dateDebut);
        $reservation->setDateFin($dateFin);
        $reservation->setPrixTotal($days * $voiture->getPrixParJour());
        $reservation->setStatut($statut);

        $voiture->setDisponible(false);

        $em->persist($reservation);
        $em->flush();

        return $reservation;
    }
}
