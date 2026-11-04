<?php

namespace App\Tests\Service;

use App\Service\CompanyConfigResolver;
use App\Service\ConfigProviderInterface;
use App\Service\FileDataReader;
use App\Service\Greenter\FormattedSigner;
use App\Service\SeeApiFactory;
use Greenter\Api;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Guards that GRE documents sent with per-company settings keep the fork's FormattedSigner.
 */
class SeeApiFactoryTest extends KernelTestCase
{
    private const RUC = '20000000001';

    private const ENV = [
        'SOL_USER' => '20000000009MODDATOS',
        'SOL_PASS' => 'moddatos',
        'AUTH_URL' => 'https://env/auth',
        'API_URL' => 'https://env/api',
        'CLIENT_ID' => 'env-id',
        'CLIENT_SECRET' => 'env-secret',
    ];

    public function testBuildForCompanyUsesInjectedSigner()
    {
        $signer = $this->createMock(FormattedSigner::class);
        $signer->expects($this->once())
            ->method('setCertificate')
            ->with(file_get_contents(__DIR__ . '/../Resources/cert.pem'));

        $shared = $this->createMock(Api::class);
        $shared->expects($this->never())->method('setCertificate');

        $factory = $this->makeFactory($shared, $signer, [self::RUC => [
            'SOL_USER' => self::RUC . 'MODDATOS',
            'SOL_PASS' => 'moddatos',
            'certificate' => 'cert.pem',
        ]]);

        $this->assertNotSame($shared, $factory->build(self::RUC));
    }

    public function testBuildWithUnknownRucUsesSharedApi()
    {
        $signer = $this->createMock(FormattedSigner::class);
        $signer->expects($this->never())->method('setCertificate');

        $shared = $this->createMock(Api::class);
        $shared->expects($this->once())->method('setCertificate')->with('default-cert');

        $factory = $this->makeFactory($shared, $signer, [self::RUC => ['SOL_USER' => 'x']]);

        $this->assertSame($shared, $factory->build('99999999999'));
    }

    public function testContainerInjectsFormattedSigner()
    {
        self::bootKernel();
        $factory = static::getContainer()->get(SeeApiFactory::class);

        $signer = new \ReflectionProperty(SeeApiFactory::class, 'signer');
        $signer->setAccessible(true);

        $this->assertInstanceOf(FormattedSigner::class, $signer->getValue($factory));
    }

    private function makeFactory(Api $shared, FormattedSigner $signer, array $companies): SeeApiFactory
    {
        $env = $this->createMock(ConfigProviderInterface::class);
        $env->method('get')->willReturnCallback(function ($key) {
            return self::ENV[$key] ?? false;
        });

        $files = $this->createMock(ConfigProviderInterface::class);
        $files->method('get')->willReturnCallback(function ($key) use ($companies) {
            if ($key === 'companies') {
                return empty($companies) ? '' : json_encode($companies);
            }
            if ($key === 'certificate') {
                return 'default-cert';
            }

            return '';
        });

        $resolver = new CompanyConfigResolver($files, $env, new FileDataReader(__DIR__ . '/../Resources'));

        return new SeeApiFactory($env, $files, $resolver, $shared, sys_get_temp_dir(), $signer);
    }
}
