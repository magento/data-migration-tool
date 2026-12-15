<?php
/**
 * Copyright © Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 */
namespace Migration\Plugin\Customer\Model;

use Magento\Customer\Model\Authentication;
use Magento\Customer\Model\Customer;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResourceModel;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Migration\Model\PasswordHashResolver;
use Migration\Model\PasswordVerifier;

class AuthenticationPluginTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var CustomerRegistry|\PHPUnit_Framework_MockObject_MockObject
     */
    private $customerRegistry;

    /**
     * @var CustomerResourceModel|\PHPUnit_Framework_MockObject_MockObject
     */
    private $customerResourceModel;

    /**
     * @var PasswordHashResolver|\PHPUnit_Framework_MockObject_MockObject
     */
    private $passwordHashResolver;

    /**
     * @var EncryptorInterface|\PHPUnit_Framework_MockObject_MockObject
     */
    private $encryptor;

    /**
     * @var Authentication|\PHPUnit_Framework_MockObject_MockObject
     */
    private $authentication;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->customerRegistry = $this->createMock(CustomerRegistry::class);
        $this->customerRegistry->expects($this->any())
            ->method('retrieve')
            ->willReturn($this->createMock(Customer::class));
        $this->customerResourceModel = $this->createMock(CustomerResourceModel::class);
        $this->passwordHashResolver = $this->createMock(PasswordHashResolver::class);
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        $this->authentication = $this->createMock(Authentication::class);
    }

    /**
     * @param PasswordVerifier $passwordVerifier
     * @return AuthenticationPlugin
     */
    private function createPlugin(PasswordVerifier $passwordVerifier)
    {
        return new AuthenticationPlugin(
            $this->customerRegistry,
            $this->customerResourceModel,
            $passwordVerifier,
            $this->passwordHashResolver,
            $this->encryptor
        );
    }

    /**
     * @return array
     */
    public static function emptyPasswordHashDataProvider()
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'false' => [false],
        ];
    }

    /**
     * @dataProvider emptyPasswordHashDataProvider
     * @param mixed $passwordHash
     * @return void
     */
    public function testBeforeAuthenticateSkipsCustomerWithoutPasswordHash($passwordHash)
    {
        $this->passwordHashResolver->expects($this->once())->method('resolve')->willReturn($passwordHash);
        $passwordVerifier = $this->createMock(PasswordVerifier::class);
        $passwordVerifier->expects($this->never())->method('verify');
        $this->encryptor->expects($this->never())->method('getHash');
        $this->customerResourceModel->expects($this->never())->method('getConnection');
        $this->customerRegistry->expects($this->never())->method('remove');

        $this->assertNull(
            $this->createPlugin($passwordVerifier)->beforeAuthenticate($this->authentication, 1, 'password')
        );
    }

    /**
     * @return void
     */
    public function testBeforeAuthenticateRehashesBcryptPassword()
    {
        $password = 'password123';
        $this->passwordHashResolver->expects($this->once())
            ->method('resolve')
            ->willReturn(password_hash($password, PASSWORD_BCRYPT));
        $this->encryptor->expects($this->once())
            ->method('getHash')
            ->with($password, true)
            ->willReturn('new-hash');
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())->method('update');
        $connection->expects($this->any())->method('quoteInto')->willReturn('entity_id = 1');
        $this->customerResourceModel->expects($this->any())->method('getConnection')->willReturn($connection);
        $this->customerResourceModel->expects($this->any())->method('getTable')->willReturnArgument(0);
        $this->customerRegistry->expects($this->once())->method('remove')->with(1);

        $this->createPlugin(new PasswordVerifier())->beforeAuthenticate($this->authentication, 1, $password);
    }
}
