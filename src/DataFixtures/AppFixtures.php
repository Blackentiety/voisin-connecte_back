<?php

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\User;
use App\Entity\Service;
use App\Entity\Proposal;
use App\Entity\Review;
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

        // 1. LES CATÉGORIES
        $categoryNames = ['Bricolage', 'Jardinage', 'Garde d\'enfants', 'Informatique', 'Soutien scolaire', 'Déménagement'];
        $categories = [];
        foreach ($categoryNames as $name) {
            $category = new Category();
            $category->setName($name);
            $manager->persist($category);
            $categories[] = $category;
        }

        // 2. LES UTILISATEURS
        $users = [];
        $badgesPossibles = ['SUPER_VOISIN', 'NOUVEAU', 'DE_CONFIANCE', 'RÉACTIF'];

        for ($i = 0; $i < 10; $i++) {
            $user = new User();
            $urlAvatar = 'https://ui-avatars.com/api/?name=' . $user->getFirstname() . '+' . $user->getLastname() . '&background=random';
            $user->setEmail($faker->unique()->email())
                ->setFirstname($faker->firstName())
                ->setLastname($faker->lastName())
                ->setPhoneNumber($faker->phoneNumber())
                ->setProfilePicture($urlAvatar)
                ->setRoles(['ROLE_USER'])
                ->setCreatedAt(\DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-1 year')));

            $user->setBadges($faker->randomElements($badgesPossibles, $faker->numberBetween(0, 2)));
            $user->setPassword($this->hasher->hashPassword($user, 'password'));

            $manager->persist($user);
            $users[] = $user;
        }

        // 3. LES SERVICES (ANNONCES)
        $services = [];
        for ($j = 0; $j < 30; $j++) {
            $service = new Service();
            $dateCreation = $faker->dateTimeBetween('-6 months');

            $service->setTitle($faker->sentence(4))
                ->setDescription($faker->paragraph(3))
                ->setLocation($faker->city())
                ->setStatus($faker->randomElement(['PENDING', 'IN_PROGRESS', 'DONE']))
                ->setIsUrgent($faker->boolean(20))
                ->setCreatedAt(\DateTimeImmutable::createFromMutable($dateCreation)) // <--- ICI
                ->setAuthor($faker->randomElement($users))
                ->setCategory($faker->randomElement($categories));

            $manager->persist($service);
            $services[] = $service;
        }

        // 4. LES CANDIDATURES (PROPOSALS)
        foreach ($services as $service) {
            $nbCandidatures = $faker->numberBetween(0, 3);
            for ($k = 0; $k < $nbCandidatures; $k++) {
                $proposal = new Proposal();
                $candidat = $faker->randomElement($users);
                while ($candidat === $service->getAuthor()) {
                    $candidat = $faker->randomElement($users);
                }

                // Date de candidature après l'annonce
                $dateAnnonce = $service->getCreatedAt()->format('Y-m-d H:i:s');
                $dateCandidature = $faker->dateTimeBetween($dateAnnonce, 'now');

                $proposal->setMessage($faker->realText(100))
                    ->setIsAccepted($faker->boolean(25))
                    ->setCreatedAt(\DateTimeImmutable::createFromMutable($dateCandidature)) // <--- ICI
                    ->setApplicant($candidat)
                    ->setService($service);

                $manager->persist($proposal);
            }
        }

        // 5. LES AVIS (REVIEWS)
        for ($l = 0; $l < 20; $l++) {
            $review = new Review();
            $serviceConcerne = $faker->randomElement($services);

            // Date de l'avis après l'annonce
            $dateAnnonce = $serviceConcerne->getCreatedAt()->format('Y-m-d H:i:s');
            $dateReview = $faker->dateTimeBetween($dateAnnonce, 'now');

            $review->setRating($faker->numberBetween(1, 5))
                ->setComment($faker->realText(50))
                ->setCreatedAt(\DateTimeImmutable::createFromMutable($dateReview)) // <--- ICI
                ->setAuthor($faker->randomElement($users))
                ->setTarget($faker->randomElement($users))
                ->setService($serviceConcerne);

            $manager->persist($review);
        }

        $manager->flush();
    }
}