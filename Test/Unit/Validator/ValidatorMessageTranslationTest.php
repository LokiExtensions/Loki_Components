<?php declare(strict_types=1);

namespace Loki\Components\Test\Unit\Validator;

use Loki\Components\Validator\DateValidator;
use Loki\Components\Validator\EmailValidator;
use Loki\Components\Validator\PastDateValidator;
use Loki\Components\Validator\ValidatorInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValidatorMessageTranslationTest extends TestCase
{
    private ?RendererInterface $originalRenderer = null;

    protected function setUp(): void
    {
        $this->originalRenderer = Phrase::getRenderer();
        Phrase::setRenderer(new class implements RendererInterface {
            public function render(array $source, array $arguments)
            {
                return '[translated] ' . end($source);
            }
        });
    }

    protected function tearDown(): void
    {
        Phrase::setRenderer($this->originalRenderer);
    }

    public function testValidEmailAddresses(): void
    {
        $validator = new EmailValidator();
        $this->assertTrue($validator->validate(''));
        $this->assertTrue($validator->validate(null));
        $this->assertTrue($validator->validate('jisse@yireo.com'));
        $this->assertTrue($validator->validate(' jisse@yireo.com '));
    }

    #[DataProvider('getInvalidValues')]
    public function testErrorMessagesAreTranslated(
        ValidatorInterface $validator,
        string $value,
        string $expectedMessage
    ): void {
        $this->assertSame(['[translated] ' . $expectedMessage], $validator->validate($value));
    }

    public static function getInvalidValues(): array
    {
        return [
            [new EmailValidator(), 'not-an-email', 'Invalid email address'],
            [new DateValidator(), '2024-13-45', 'Invalid date format'],
            [new PastDateValidator(), ((int)date('Y') + 1) . '-01-01', 'Date needs to be in the past'],
        ];
    }
}
