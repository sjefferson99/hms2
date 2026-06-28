<?php

namespace Database\Seeders;

use Carbon\Carbon;
use HMS\Auth\PasswordStore;
use HMS\Entities\Role;
use HMS\Entities\User;
use HMS\Repositories\RoleRepository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use LaravelDoctrine\ORM\Facades\EntityManager;

class UserTableSeeder extends Seeder
{
    /**
     * @var int
     */
    private $numUsersToCreate = 200;

    /**
     * @var int
     */
    private $proportionCurrentMembers = 2;

    /**
     * @var bool
     */
    private $createAdmin = true;

    /**
     * @var RoleRepository
     */
    protected $roleRepository;

    /**
     * @var PasswordStore
     */
    protected $passwordStore;

    /**
     * Create a new TableSeeder instance.
     *
     * @param RoleRepository $roleRepository
     * @param PasswordStore  $passwordStore
     */
    public function __construct(RoleRepository $roleRepository, PasswordStore $passwordStore)
    {
        $this->roleRepository = $roleRepository;
        $this->passwordStore = $passwordStore;
    }

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // number of current members to create
        $createCurrentMembers = floor($this->numUsersToCreate / $this->proportionCurrentMembers);

        $numLeftToCreate = $this->numUsersToCreate - $createCurrentMembers;

        // split the others equally

        $roles = [Role::MEMBER_APPROVAL, Role::MEMBER_PAYMENT, Role::MEMBER_YOUNG, Role::MEMBER_EX];

        $createOtherUsers = floor($numLeftToCreate / count($roles));

        // any left over? make them current members
        $numLeftToCreate = $numLeftToCreate - (count($roles) * $createOtherUsers);
        $createCurrentMembers += $numLeftToCreate;

        // Collect all users so we can persist first, then set passwords.
        // DoctrinePasswordStore::add() looks up the user in the DB, so users must
        // be flushed before passwords can be set. KerberosPasswordStore::add() does
        // not depend on DB state so this ordering is safe for both drivers.
        $allUsers = new Collection();

        entity(User::class, $createCurrentMembers)
            ->make()
            ->each(function ($u) use (&$allUsers) {
                $u->getRoles()->add($this->roleRepository->findOneByName(Role::MEMBER_CURRENT));
                EntityManager::persist($u);
                $allUsers->push(['user' => $u, 'password' => 'password']);
            });

        foreach ($roles as $role) {
            entity(User::class, $createOtherUsers)
                ->make()
                ->each(function ($u) use ($role, &$allUsers) {
                    $u->getRoles()->add($this->roleRepository->findOneByName($role));
                    EntityManager::persist($u);
                    $allUsers->push(['user' => $u, 'password' => 'password']);
                });
        }

        $admin = null;
        if ($this->createAdmin === true) {
            $admin = new User('Admin', 'Admin', 'admin', 'hmsadmin@nottinghack.org.uk');
            $admin->getRoles()->add($this->roleRepository->findOneByName(Role::SUPERUSER));
            $admin->setEmailVerifiedAt(new Carbon);
            EntityManager::persist($admin);
        }

        // Flush all users to the DB before setting passwords
        EntityManager::flush();

        $allUsers->each(function ($entry) {
            $this->passwordStore->add($entry['user']->getUsername(), $entry['password']);
        });

        if ($admin !== null) {
            $this->passwordStore->add($admin->getUsername(), 'admin');
        }
    }
}
