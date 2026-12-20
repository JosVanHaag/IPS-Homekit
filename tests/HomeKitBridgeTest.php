<?php

declare(strict_types=1);

include_once __DIR__ . '/HomeKitBaseTest.php';

class HomeKitBridgeTest extends HomeKitBaseTest
{
    public function testCreate(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);
        $this->assertEquals(1, count(IPS_GetInstanceListByModuleID($this->bridgeModuleID)));
        $this->assertEquals(1, count(IPS_GetInstanceListByModuleID($this->serverModuleID)));
        $this->assertEquals(IPS_GetInstanceListByModuleID($this->serverModuleID)[0], IPS_GetInstance($bridgeID)['ConnectionID']);
    }

    public function testConfigurationForParent(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);
        $form = json_decode(IPS_GetConfigurationForParent($bridgeID), true);

        $this->assertEquals([
            'Port'   => IPS_GetProperty($bridgeID, 'BridgePort'),
            'UseSSL' => false,
        ], $form);
    }

    public function testConfigurationForm(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);
        $this->assertNotEquals(null, json_decode(IPS_GetConfigurationForm($bridgeID), true));
    }

    public function testAccessories(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);

        $bridgeInterface = IPS\InstanceManager::getInstanceInterface($bridgeID);

        //Check if the generated content matches our test file
        $this->assertEquals(json_decode(file_get_contents(__DIR__ . '/exports/None.json'), true), $bridgeInterface->DebugAccessories());
    }

    public function testAccessoryIDNotReused(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);

        $vid = IPS_CreateVariable(0 /* Boolean */);

        IPS_SetVariableCustomAction($vid, 10001); //Any valid ID will do

        $accessory = [
            'ID'         => 0,
            'Name'       => 'Test',
            'VariableID' => $vid
        ];

        IPS_SetProperty($bridgeID, 'AccessoryLightbulbSwitch', json_encode([$accessory]));
        IPS_ApplyChanges($bridgeID);
        $this->assertEquals(2, json_decode(IPS_GetProperty($bridgeID, 'AccessoryLightbulbSwitch'), true)[0]['ID']);

        IPS_SetProperty($bridgeID, 'AccessoryLightbulbSwitch', json_encode([]));
        IPS_ApplyChanges($bridgeID);

        //A removed ID must not be handed out again. Home would not accept the new accessory under it
        IPS_SetProperty($bridgeID, 'AccessoryLightbulbSwitch', json_encode([$accessory]));
        IPS_ApplyChanges($bridgeID);
        $this->assertEquals(3, json_decode(IPS_GetProperty($bridgeID, 'AccessoryLightbulbSwitch'), true)[0]['ID']);
    }

    public function testAccessoryIDCounterKeepsConfiguration(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);

        $vid = IPS_CreateVariable(0 /* Boolean */);

        IPS_SetVariableCustomAction($vid, 10001); //Any valid ID will do

        IPS_SetProperty($bridgeID, 'AccessoryLightbulbSwitch', json_encode([
            [
                'ID'         => 46,
                'Name'       => 'Test',
                'VariableID' => $vid
            ]
        ]));
        IPS_ApplyChanges($bridgeID);
        $configurationNumber = IPS_GetProperty($bridgeID, 'ConfigurationNumber');

        //A bridge from before the counter existed: catching up must not announce a new configuration
        IPS_SetProperty($bridgeID, 'HighestAccessoryID', '');
        IPS_ApplyChanges($bridgeID);
        $this->assertEquals('46', IPS_GetProperty($bridgeID, 'HighestAccessoryID'));
        $this->assertEquals($configurationNumber, IPS_GetProperty($bridgeID, 'ConfigurationNumber'));
    }

    public function testAccessoryIDAboveExisting(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);

        $vid = IPS_CreateVariable(0 /* Boolean */);

        IPS_SetVariableCustomAction($vid, 10001); //Any valid ID will do

        IPS_SetProperty($bridgeID, 'AccessoryLightbulbSwitch', json_encode([
            [
                'ID'         => 46,
                'Name'       => 'Test',
                'VariableID' => $vid
            ]
        ]));
        IPS_ApplyChanges($bridgeID);

        IPS_SetProperty($bridgeID, 'AccessoryLightbulbSwitch', json_encode([]));
        IPS_ApplyChanges($bridgeID);

        IPS_SetProperty($bridgeID, 'AccessoryLightbulbSwitch', json_encode([
            [
                'ID'         => 0,
                'Name'       => 'Test',
                'VariableID' => $vid
            ]
        ]));
        IPS_ApplyChanges($bridgeID);
        $this->assertEquals(47, json_decode(IPS_GetProperty($bridgeID, 'AccessoryLightbulbSwitch'), true)[0]['ID']);
    }

    public function testSetupCode(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);

        $bridgeInterface = IPS\InstanceManager::getInstanceInterface($bridgeID);

        $setupCode = $bridgeInterface->RestartPairing();

        $this->assertTrue(preg_match('/\d{4}-\d{4}/', $setupCode) == 1);
    }

    public function testHTTPInvalidResponse(): void
    {
        $bridgeID = IPS_CreateInstance($this->bridgeModuleID);

        $bridgeInterface = IPS\InstanceManager::getInstanceInterface($bridgeID);

        $setupCode = $bridgeInterface->RestartPairing();

        $serverID = IPS_GetInstance($bridgeID)['ConnectionID'];

        $serverInterface = IPS\InstanceManager::getInstanceInterface($serverID);

        $clientIP = '127.0.0.1';
        $clientPort = 34455;

        $data = "Totally Invalid Packet\r\n\r\n\r\n";
        $serverInterface->PushConnect($clientIP, $clientPort);
        $serverInterface->PushPacket($data, $clientIP, $clientPort);

        $this->assertTrue($serverInterface->HasPacket());

        $this->assertEquals([
            'Type'       => 0 /* Data */,
            'Buffer'     => 'HTTP/1.1 500 Internal Server Error' . "\r\n\r\n",
            'ClientIP'   => $clientIP,
            'ClientPort' => $clientPort,
        ], $serverInterface->PeekPacket());
    }
}
