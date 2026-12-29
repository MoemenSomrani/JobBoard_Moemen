<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Application;
use App\Entity\Candidate;
use App\Entity\Company;
use App\Entity\Job;
use App\Entity\Skill;
use App\Entity\User;
use App\Repository\JobRepository;
use App\Service\ApplicationManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Full end-to-end scenario test — Moemen
 *
 * Covers every role (admin, company/recruiter, candidate) and every
 * service (SecurityController, HomeController, CompanyController,
 * CandidateController, AdminController, ApplicationManager,
 * JobRepository).
 *
 * setUp() recreates the SQLite test schema before each test so there are
 * no unique-constraint collisions between runs.
 */
final class ScenarioTest extends WebTestCase
{
    private KernelBrowser $client;

    // -------------------------------------------------------------------------
    // Boot kernel once per test, then wipe + recreate the schema
    // -------------------------------------------------------------------------

    protected function setUp(): void
    {
        // createClient() boots the kernel; must be called before getContainer()
        $this->client = static::createClient();

        $em     = $this->em();
        $tool   = new SchemaTool($em);
        $metas  = $em->getMetadataFactory()->getAllMetadata();

        $tool->dropSchema($metas);
        $tool->createSchema($metas);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function makeUser(
        string $email,
        array  $roles,
        string $firstName = 'Moemen',
        string $lastName  = 'Test',
    ): User {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $em     = $this->em();

        $user = (new User())
            ->setEmail($email)
            ->setRoles($roles)
            ->setFirstName($firstName)
            ->setLastName($lastName);
        $user->setPassword($hasher->hashPassword($user, 'password'));
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function makeCompany(User $owner, string $name = 'Moemen Corp'): Company
    {
        $em      = $this->em();
        $company = (new Company())
            ->setName($name)
            ->setCity('Tunis')
            ->setDescription('Test company created by Moemen.')
            ->setOwner($owner);
        $em->persist($company);
        $em->flush();

        return $company;
    }

    private function makeCandidate(User $user): Candidate
    {
        $em        = $this->em();
        $skill     = (new Skill())->setName('PHP');
        $candidate = (new Candidate())
            ->setUser($user)
            ->setHeadline('Full-stack developer — Moemen')
            ->setSummary('Looking for opportunities.');
        $candidate->addSkill($skill);
        $em->persist($skill);
        $em->persist($candidate);
        $em->flush();

        return $candidate;
    }

    private function makeJob(Company $company, bool $published = true): Job
    {
        $em  = $this->em();
        $job = (new Job())
            ->setCompany($company)
            ->setTitle('Symfony Developer — Moemen')
            ->setDescription('Build great things.')
            ->setContractType('CDI')
            ->setLocation('Tunis')
            ->setRemote(true)
            ->setPublished($published);
        $em->persist($job);
        $em->flush();

        return $job;
    }

    /**
     * Log in with the shared $this->client and return it for chaining.
     */
    private function loginAs(string $email, string $password = 'password'): KernelBrowser
    {
        $loginPage = $this->client->request('GET', '/login');
        $csrf      = $loginPage->filter('input[name="_csrf_token"]')->attr('value');

        $this->client->request('POST', '/login', [
            'email'       => $email,
            'password'    => $password,
            '_csrf_token' => $csrf,
        ]);

        return $this->client;
    }

    // =========================================================================
    // 1. PUBLIC LAYER — HomeController
    // =========================================================================

    public function testHomepageShowsPublishedJobs(): void
    {
        $owner   = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company = $this->makeCompany($owner);
        $this->makeJob($company, true);

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.cards');
        self::assertSelectorTextContains('.brand', 'JobBoard');
    }

    public function testHomepageSearchFiltersByTitle(): void
    {
        $owner   = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company = $this->makeCompany($owner);
        $this->makeJob($company, true);

        $this->client->request('GET', '/?q=Symfony+Developer');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cards', 'Symfony Developer');
    }

    public function testHomepageSearchReturnsNothingForGibberish(): void
    {
        $this->client->request('GET', '/?q=xyzzy_no_match_moomen');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('p', 'No published jobs found.');
    }

    public function testJobDetailPageLoads(): void
    {
        $owner   = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company = $this->makeCompany($owner);
        $job     = $this->makeJob($company, true);

        $this->client->request('GET', '/jobs/' . $job->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Symfony Developer');
    }

    public function testJobDetailPageReturns404ForUnknownId(): void
    {
        $this->client->request('GET', '/jobs/999999');

        self::assertResponseStatusCodeSame(404);
    }

    // =========================================================================
    // 2. SECURITY — SecurityController (login / logout)
    // =========================================================================

    public function testLoginPageLoads(): void
    {
        $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
        self::assertSelectorExists('input[name="email"]');
        self::assertSelectorExists('input[name="password"]');
        self::assertSelectorExists('input[name="_csrf_token"]');
    }

    public function testSuccessfulLoginRedirectsHome(): void
    {
        $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $this->loginAs('candidate@moemen.test');

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav', 'Logout');
    }

    public function testWrongPasswordShowsErrorOnLoginPage(): void
    {
        $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $this->loginAs('candidate@moemen.test', 'wrong_password');

        // Symfony redirects back to /login on bad credentials
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.flash');
    }

    public function testLogoutRedirectsHome(): void
    {
        $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $this->loginAs('candidate@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/logout');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href*="logout"]');
    }

    // =========================================================================
    // 3. ADMIN — AdminController
    // =========================================================================

    public function testAdminDashboardRequiresLogin(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/login');
    }

    public function testAdminDashboardLoadsForAdmin(): void
    {
        $this->makeUser('admin@moemen.test', ['ROLE_ADMIN']);
        $this->loginAs('admin@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Administration dashboard');
        self::assertSelectorExists('.stats');
    }

    public function testAdminDashboardShowsAllCounterLabels(): void
    {
        $this->makeUser('admin@moemen.test', ['ROLE_ADMIN']);
        $this->loginAs('admin@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.stats', 'Candidates');
        self::assertSelectorTextContains('.stats', 'Companies');
        self::assertSelectorTextContains('.stats', 'Jobs');
        self::assertSelectorTextContains('.stats', 'Applications');
    }

    public function testAdminTeamsPageLoads(): void
    {
        $this->makeUser('admin@moemen.test', ['ROLE_ADMIN']);
        $this->loginAs('admin@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/admin/teams');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Teams');
    }

    public function testAdminIsForbiddenForCandidate(): void
    {
        $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $this->loginAs('candidate@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    // =========================================================================
    // 4. COMPANY — CompanyController
    // =========================================================================

    public function testCompanyJobsRequiresLogin(): void
    {
        $this->client->request('GET', '/company/jobs');

        self::assertResponseRedirects('/login');
    }

    public function testCompanyJobsListLoads(): void
    {
        $owner = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $this->makeCompany($owner);
        $this->loginAs('recruiter@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/company/jobs');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Company jobs');
    }

    public function testCompanyCreateJobFormLoads(): void
    {
        $owner = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $this->makeCompany($owner);
        $this->loginAs('recruiter@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/company/jobs/new');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
        self::assertSelectorExists('input[name="title"]');
        self::assertSelectorExists('select[name="contractType"]');
    }

    public function testCompanyCreateJobPost(): void
    {
        $owner = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $this->makeCompany($owner);
        $this->loginAs('recruiter@moemen.test');
        $this->client->followRedirects();

        $formPage = $this->client->request('GET', '/company/jobs/new');
        $csrf     = $formPage->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/company/jobs/new', [
            'title'        => 'Backend Dev — Moemen',
            'description'  => 'Write clean PHP code.',
            'contractType' => 'CDI',
            'location'     => 'Tunis',
            'remote'       => '1',
            'published'    => '1',
            '_token'       => $csrf,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cards', 'Backend Dev — Moemen');
    }

    public function testCompanyJobsIsForbiddenForCandidate(): void
    {
        $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $this->loginAs('candidate@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/company/jobs');

        self::assertResponseStatusCodeSame(403);
    }

    // =========================================================================
    // 5. CANDIDATE — CandidateController
    // =========================================================================

    public function testCandidateApplicationsRequiresLogin(): void
    {
        $this->client->request('GET', '/candidate/applications');

        self::assertResponseRedirects('/login');
    }

    public function testCandidateApplicationsPageLoads(): void
    {
        $candUser = $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $this->makeCandidate($candUser);
        $this->loginAs('candidate@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/candidate/applications');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'My applications');
    }

    public function testCandidateApplyFormLoads(): void
    {
        $recruiter = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company   = $this->makeCompany($recruiter);
        $job       = $this->makeJob($company, true);
        $candUser  = $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $this->makeCandidate($candUser);
        $this->loginAs('candidate@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/candidate/jobs/' . $job->getId() . '/apply');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
        self::assertSelectorExists('textarea[name="coverLetter"]');
    }

    public function testCandidateSubmitApplication(): void
    {
        $recruiter = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company   = $this->makeCompany($recruiter);
        $job       = $this->makeJob($company, true);
        $candUser  = $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $this->makeCandidate($candUser);
        $this->loginAs('candidate@moemen.test');
        $this->client->followRedirects();

        $formPage = $this->client->request('GET', '/candidate/jobs/' . $job->getId() . '/apply');
        $csrf     = $formPage->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/candidate/jobs/' . $job->getId() . '/apply', [
            'coverLetter' => 'I am Moemen and I am a great fit for this role.',
            '_token'      => $csrf,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'My applications');

        $apps  = $this->em()->getRepository(Application::class)->findAll();
        $found = false;
        foreach ($apps as $app) {
            if ($app->getJob()->getId() === $job->getId()) {
                $found = true;
                break;
            }
        }
        self::assertTrue($found, 'Application was not persisted in the database.');
    }

    public function testCandidateCannotApplyTwice(): void
    {
        $recruiter = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company   = $this->makeCompany($recruiter);
        $job       = $this->makeJob($company, true);
        $candUser  = $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $candidate = $this->makeCandidate($candUser);

        $manager = static::getContainer()->get(ApplicationManager::class);
        $manager->apply($candidate, $job, 'First application by Moemen.');

        $this->loginAs('candidate@moemen.test');
        $this->client->followRedirects();

        $formPage = $this->client->request('GET', '/candidate/jobs/' . $job->getId() . '/apply');
        $csrf     = $formPage->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/candidate/jobs/' . $job->getId() . '/apply', [
            'coverLetter' => 'Trying to apply again.',
            '_token'      => $csrf,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash', 'already applied');
    }

    public function testCandidateCannotApplyToUnpublishedJob(): void
    {
        $recruiter = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company   = $this->makeCompany($recruiter);
        $job       = $this->makeJob($company, false); // draft
        $candUser  = $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $candidate = $this->makeCandidate($candUser);

        $manager = static::getContainer()->get(ApplicationManager::class);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('not open');
        $manager->apply($candidate, $job, 'Cover letter by Moemen.');
    }

    public function testCandidateAreaForbiddenForRecruiter(): void
    {
        $owner = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $this->makeCompany($owner);
        $this->loginAs('recruiter@moemen.test');
        $this->client->followRedirects();

        $this->client->request('GET', '/candidate/applications');

        self::assertResponseStatusCodeSame(403);
    }

    // =========================================================================
    // 6. APPLICATION MANAGER SERVICE
    // =========================================================================

    public function testApplicationManagerPersistsApplication(): void
    {
        $recruiter = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company   = $this->makeCompany($recruiter);
        $job       = $this->makeJob($company, true);
        $candUser  = $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $candidate = $this->makeCandidate($candUser);

        $manager = static::getContainer()->get(ApplicationManager::class);
        $app     = $manager->apply($candidate, $job, 'Motivated by Moemen.');

        self::assertInstanceOf(Application::class, $app);
        self::assertNotNull($app->getId());
        self::assertSame('SUBMITTED', $app->getStatus());
        self::assertSame('Motivated by Moemen.', $app->getCoverLetter());
    }

    public function testApplicationManagerRejectsDuplicateViaService(): void
    {
        $recruiter = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company   = $this->makeCompany($recruiter);
        $job       = $this->makeJob($company, true);
        $candUser  = $this->makeUser('candidate@moemen.test', ['ROLE_CANDIDATE']);
        $candidate = $this->makeCandidate($candUser);

        $manager = static::getContainer()->get(ApplicationManager::class);
        $manager->apply($candidate, $job, 'First.');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('already applied');
        $manager->apply($candidate, $job, 'Second attempt by Moemen.');
    }

    // =========================================================================
    // 7. JOB REPOSITORY
    // =========================================================================

    public function testJobRepositoryReturnsOnlyPublished(): void
    {
        $owner   = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company = $this->makeCompany($owner);
        $this->makeJob($company, true);
        $this->makeJob($company, false); // draft — must not appear

        /** @var JobRepository $repo */
        $repo   = $this->em()->getRepository(Job::class);
        $result = $repo->findPublished('Symfony Developer');

        self::assertNotEmpty($result);
        foreach ($result as $job) {
            self::assertTrue($job->isPublished(), 'findPublished() returned an unpublished job.');
        }
    }

    public function testJobRepositoryPartialTitleSearch(): void
    {
        $owner   = $this->makeUser('recruiter@moemen.test', ['ROLE_COMPANY']);
        $company = $this->makeCompany($owner);
        $this->makeJob($company, true);

        /** @var JobRepository $repo */
        $repo   = $this->em()->getRepository(Job::class);
        $result = $repo->findPublished('Symfony'); // partial match

        self::assertNotEmpty($result);
    }
}
