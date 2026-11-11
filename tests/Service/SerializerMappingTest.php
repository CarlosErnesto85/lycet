<?php

namespace App\Tests\Service;

use Greenter\Model\Perception\Perception;
use Greenter\Model\Retention\Retention;
use JMS\Serializer\SerializerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Fields added by greenter v5.4 must be mapped in config/serializer.
 */
class SerializerMappingTest extends KernelTestCase
{
    private function serializer(): SerializerInterface
    {
        self::bootKernel();

        return static::getContainer()->get('jms_serializer');
    }

    public function testPerceptionMapsIndExcepcionalAndPaymentNumero()
    {
        $json = json_encode([
            'serie' => 'P001',
            'correlativo' => '1',
            'indExcepcional' => '01',
            'details' => [
                ['cobros' => [['numero' => 1, 'moneda' => 'PEN', 'importe' => 100.0]]],
            ],
        ]);

        /** @var Perception $perception */
        $perception = $this->serializer()->deserialize($json, Perception::class, 'json');

        $this->assertSame('01', $perception->getIndExcepcional());
        $this->assertSame(1, $perception->getDetails()[0]->getCobros()[0]->getNumero());
    }

    public function testRetentionMapsPaymentNumero()
    {
        $json = json_encode([
            'serie' => 'R001',
            'correlativo' => '1',
            'details' => [
                ['pagos' => [['numero' => 2, 'moneda' => 'PEN', 'importe' => 100.0]]],
            ],
        ]);

        /** @var Retention $retention */
        $retention = $this->serializer()->deserialize($json, Retention::class, 'json');

        $this->assertSame(2, $retention->getDetails()[0]->getPagos()[0]->getNumero());
    }
}
