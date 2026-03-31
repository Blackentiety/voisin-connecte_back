<?php

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Proposal;
use App\Entity\Review;
use App\Entity\Service;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    private UserPasswordHasherInterface $hasher;

    public function __construct(UserPasswordHasherInterface $hasher)
    {
        $this->hasher = $hasher;
    }

    public function load(ObjectManager $manager): void
    {

        $faker = Factory::create('fr_FR');

        // ==========================================
        // 1. CRÉATION DES CATÉGORIES
        // ==========================================
        $categoryNames = ['Bricolage', 'Jardinage', 'Garde d\'enfants', 'Informatique', 'Soutien scolaire', 'Déménagement'];
        $categories = [];

        foreach ($categoryNames as $name) {
            $category = new Category();
            $category->setName($name);
            $manager->persist($category);

            $categories[] = $category;
        }

        // ==========================================
        // 2. CRÉATION DES UTILISATEURS
        // ==========================================
        $users = [];
        $badgesPossibles = ['SUPER_VOISIN', 'NOUVEAU', 'DE_CONFIANCE', 'RÉACTIF'];

        for ($i = 0; $i < 10; $i++) {
            $user = new User();
            $user->setEmail($faker->unique()->email())
                ->setFirstname($faker->firstName())
                ->setLastname($faker->lastName())
                ->setPhoneNumber($faker->phoneNumber())
                ->setRoles(['ROLE_USER'])
                ->setCreatedAt(\DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-1 year')));

            // Distribution aléatoire des badges français
            $badges = $faker->randomElements($badgesPossibles, $faker->numberBetween(0, 2));
            $user->setBadges($badges);

            // Sécurisation du mot de passe ('password' pour tout le monde)
            $hash = $this->hasher->hashPassword($user, 'password');
            $user->setPassword($hash);

            $manager->persist($user);
            $users[] = $user;
        }

        // ==========================================
        // 3. CRÉATION DES SERVICES (ANNONCES)
        // ==========================================
        $services = [];
        $statuts = ['PENDING', 'IN_PROGRESS', 'DONE'];

        for ($j = 0; $j < 30; $j++) {
            $service = new Service();
            // On tire une date au hasard dans les 6 derniers mois
            $dateCreation = $faker->dateTimeBetween('-6 months');

            $service->setTitle($faker->sentence(4))
                ->setDescription($faker->paragraph(3))
                ->setLocation($faker->city())
                ->setStatus($faker->randomElement($statuts))
                ->setIsUrgent($faker->boolean(20)) // 20% de chances d'être urgent
                ->setCreatedAt(\DateTimeImmutable::createFromMutable($dateCreation))
                ->setAuthor($faker->randomElement($users))
                ->setCategory($faker->randomElement($categories));

            $manager->persist($service);
            $services[] = $service;
        }

        // ==========================================
        // 4. CRÉATION DES CANDIDATURES (PROPOSALS)
        // ==========================================
        foreach ($services as $service) {
            // Chaque annonce a entre 0 et 3 candidatures
            $nbCandidatures = $faker->numberBetween(0, 3);

            for ($k = 0; $k < $nbCandidatures; $k++) {
                $proposal = new Proposal();

                // On choisit un candidat au hasard
                $candidat = $faker->randomElement($users);

                // Le candidat ne peut pas être l'auteur de l'annonce !
                while ($candidat === $service->getAuthor()) {
                    $candidat = $faker->randomElement($users);
                }

                // La date de candidature doit être APRES la création de l'annonce
                $dateAnnonce = $service->getCreatedAt()->format('Y-m-d H:i:s');
                $dateCandidature = $faker->dateTimeBetween($dateAnnonce, 'now');

                $proposal->setMessage($faker->realText(100))
                    ->setIsAccepted($faker->boolean(25)) // 25% de chance d'être acceptée
                    ->setCreatedAt(\DateTimeImmutable::createFromMutable($dateCandidature))
                    ->setApplicant($candidat)
                    ->setService($service);

                $manager->persist($proposal);
            }
        }

        // ==========================================
        // 5. CRÉATION DES AVIS (REVIEWS)
        // ==========================================
        for ($l = 0; $l < 20; $l++) {
            $review = new Review();
            $serviceConcerne = $faker->randomElement($services);

            $review->setRating($faker->numberBetween(1, 5))
                ->setComment($faker->realText(50))
                ->setAuthor($faker->randomElement($users))
                ->setTarget($faker->randomElement($users))
                ->setService($serviceConcerne);

            $manager->persist($review);
        }

        $manager->flush();
    }
}