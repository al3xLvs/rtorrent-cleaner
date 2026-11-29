<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Rpc;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rpc\Protocol;
use Rtcleaner\Rpc\RpcException;
use Rtcleaner\Rpc\XmlRpcCodec;

final class XmlRpcCodecTest extends TestCase
{
    public function testDescribesTheProtocol(): void
    {
        $codec = new XmlRpcCodec();

        $this->assertSame(Protocol::Xml, $codec->protocol());
        $this->assertSame('text/xml', $codec->contentType());
    }

    public function testEncodesAMethodCall(): void
    {
        $this->assertSame(
            '<?xml version="1.0" encoding="UTF-8"?><methodCall><methodName>d.multicall2</methodName><params>'
            .'<param><value><string></string></value></param>'
            .'<param><value><string>default</string></value></param>'
            .'<param><value><string>d.hash=</string></value></param>'
            .'</params></methodCall>',
            (new XmlRpcCodec())->encodeRequest('d.multicall2', ['', 'default', 'd.hash='])
        );
    }

    public function testEncodesAMethodCallWithoutParameters(): void
    {
        $this->assertSame(
            '<?xml version="1.0" encoding="UTF-8"?><methodCall><methodName>directory.default</methodName><params></params></methodCall>',
            (new XmlRpcCodec())->encodeRequest('directory.default', [])
        );
    }

    public function testEncodesEveryParameterType(): void
    {
        $xml = (new XmlRpcCodec())->encodeRequest('m', [
            'a & b <c> "d"',
            "line\r\nbreak",
            'é ✓',
            42,
            -2147483648,
            5368709120,
            true,
            false,
            ['x', 1],
            ['key' => 'value', 'n' => 2]
        ]);

        $this->assertStringContainsString('<string>a &amp; b &lt;c&gt; "d"</string>', $xml);
        $this->assertStringContainsString('<string>line&#13;'."\n".'break</string>', $xml);
        $this->assertStringContainsString('<string>é ✓</string>', $xml);
        $this->assertStringContainsString('<i4>42</i4>', $xml);
        $this->assertStringContainsString('<i4>-2147483648</i4>', $xml);
        $this->assertStringContainsString('<i8>5368709120</i8>', $xml);
        $this->assertStringContainsString('<boolean>1</boolean>', $xml);
        $this->assertStringContainsString('<boolean>0</boolean>', $xml);
        $this->assertStringContainsString('<array><data><value><string>x</string></value><value><i4>1</i4></value></data></array>', $xml);
        $this->assertStringContainsString('<struct><member><name>key</name><value><string>value</string></value></member><member><name>n</name><value><i4>2</i4></value></member></struct>', $xml);

        $document = new \DOMDocument();
        $this->assertTrue($document->loadXML($xml), 'the request is well-formed XML');
        $this->assertSame("line\r\nbreak", $document->getElementsByTagName('string')->item(1)?->textContent);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidParameters(): iterable
    {
        yield 'invalid UTF-8' => ["caf\xE9"];
        yield 'control character' => ["a\x01b"];
        yield 'float' => [1.5];
        yield 'null' => [null];
        yield 'object' => [new \stdClass()];
    }

    #[DataProvider('invalidParameters')]
    public function testRejectsParametersItCannotEncode(mixed $parameter): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new XmlRpcCodec())->encodeRequest('m', [$parameter]);
    }

    public function testDecodesAnIndentedXmlrpcCResponse(): void
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\r\n<methodResponse>\r\n<params>\r\n<param><value><array><data>\r\n"
            ."<value><array><data>\r\n<value><string>0123456789ABCDEF0123456789ABCDEF01234567</string></value>\r\n"
            ."<value><string>Big &amp; small</string></value>\r\n<value><i8>5368709120</i8></value>\r\n</data></array></value>\r\n"
            ."<value><array><data>\r\n<value>untyped is a string</value>\r\n<value><string></string></value>\r\n<value><i8>0</i8></value>\r\n</data></array></value>\r\n"
            ."</data></array></value></param>\r\n</params>\r\n</methodResponse>\r\n";

        $this->assertSame([
            ['0123456789ABCDEF0123456789ABCDEF01234567', 'Big & small', 5368709120],
            ['untyped is a string', '', 0]
        ], (new XmlRpcCodec())->decodeResponse($xml));
    }

    public function testDecodesASingleLineTinyxml2Response(): void
    {
        // Two <i8> on the same line: the regex of the previous client merged them.
        $xml = '<?xml version="1.0"?><methodResponse><params><param><value><array><data>'
            .'<value><array><data><value><string>a.mkv</string></value><value><i8>1</i8></value></data></array></value>'
            .'<value><array><data><value><string>b.srt</string></value><value><i8>22</i8></value></data></array></value>'
            .'</data></array></value></param></params></methodResponse>';

        $this->assertSame([['a.mkv', 1], ['b.srt', 22]], (new XmlRpcCodec())->decodeResponse($xml));
    }

    public function testDecodesEmptyArrays(): void
    {
        $codec = new XmlRpcCodec();

        $this->assertSame([], $codec->decodeResponse('<?xml version="1.0"?><methodResponse><params><param><value><array><data/></array></value></param></params></methodResponse>'));
        $this->assertSame([], $codec->decodeResponse("<methodResponse><params><param><value><array><data>\r\n</data></array></value></param></params></methodResponse>"));
    }

    public function testDecodesEveryValueType(): void
    {
        $xml = '<methodResponse><params><param><value><struct>'
            .'<member><name>string</name><value><string>été ✓</string></value></member>'
            .'<member><name>empty</name><value><string/></value></member>'
            .'<member><name>i4</name><value><i4>-12</i4></value></member>'
            .'<member><name>int</name><value><int>+7</int></value></member>'
            .'<member><name>zeros</name><value><i8>0042</i8></value></member>'
            .'<member><name>true</name><value><boolean>1</boolean></value></member>'
            .'<member><name>false</name><value><boolean>0</boolean></value></member>'
            .'<member><name>double</name><value><double>1.5</double></value></member>'
            .'<member><name>base64</name><value><base64>'."Y2Fm\r\n6Q==".'</base64></value></member>'
            .'<member><name>nil</name><value><nil/></value></member>'
            .'<member><name>date</name><value><dateTime.iso8601>20261128T10:00:00</dateTime.iso8601></value></member>'
            .'</struct></value></param></params></methodResponse>';

        $this->assertSame([
            'string' => 'été ✓',
            'empty'  => '',
            'i4'     => -12,
            'int'    => 7,
            'zeros'  => 42,
            'true'   => true,
            'false'  => false,
            'double' => 1.5,
            'base64' => "caf\xE9",
            'nil'    => null,
            'date'   => '20261128T10:00:00'
        ], (new XmlRpcCodec())->decodeResponse($xml));
    }

    public function testDecodesTheApacheDialect(): void
    {
        $xml = '<methodResponse xmlns:ex="http://ws.apache.org/xmlrpc/namespaces/extensions"><params><param>'
            .'<value><ex:i8>5368709120</ex:i8></value></param></params></methodResponse>';

        $this->assertSame(5368709120, (new XmlRpcCodec())->decodeResponse($xml));
    }

    public function testDecodesIntegersTooLargeForPhpAsFloats(): void
    {
        $value = (new XmlRpcCodec())->decodeResponse('<methodResponse><params><param><value><i8>9223372036854775808</i8></value></param></params></methodResponse>');

        $this->assertSame(9.223372036854775808E18, $value);
    }

    public function testThrowsTheFault(): void
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\r\n<methodResponse>\r\n<fault>\r\n<value><struct>\r\n"
            ."<member><name>faultCode</name>\r\n<value><i4>-506</i4></value></member>\r\n"
            ."<member><name>faultString</name>\r\n<value><string>Method 'd.nope' not defined</string></value></member>\r\n"
            ."</struct></value>\r\n</fault>\r\n</methodResponse>\r\n";

        try {
            (new XmlRpcCodec())->decodeResponse($xml);
            $this->fail('A FaultException was expected.');
        } catch (FaultException $e) {
            $this->assertSame("Method 'd.nope' not defined", $e->getFaultString());
            $this->assertSame(-506, $e->getFaultCode());
            $this->assertSame("rtorrent returned an error: Method 'd.nope' not defined (code: -506)", $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidResponses(): iterable
    {
        $wrap = fn (string $value) => '<methodResponse><params><param><value>'.$value.'</value></param></params></methodResponse>';

        yield 'empty body' => [''];
        yield 'not XML' => ['{"jsonrpc":"2.0"}'];
        yield 'truncated XML' => ['<methodResponse><params><param><value><string>abc'];
        yield 'invalid UTF-8' => [$wrap("<string>caf\xE9</string>")];
        yield 'other root element' => ['<methodCall/>'];
        yield 'no params' => ['<methodResponse/>'];
        yield 'array without data' => [$wrap('<array/>')];
        yield 'two types in a value' => [$wrap('<string>a</string><string>b</string>')];
        yield 'unsupported type' => [$wrap('<float>1</float>')];
        yield 'malformed integer' => [$wrap('<i8>12a</i8>')];
        yield 'malformed boolean' => [$wrap('<boolean>yes</boolean>')];
        yield 'malformed base64' => [$wrap('<base64>@@@</base64>')];
        yield 'fault without faultString' => ['<methodResponse><fault><value><struct/></value></fault></methodResponse>'];
    }

    #[DataProvider('invalidResponses')]
    public function testRejectsInvalidResponses(string $body): void
    {
        $this->expectException(RpcException::class);

        try {
            (new XmlRpcCodec())->decodeResponse($body);
        } catch (FaultException $e) {
            $this->fail('A malformed response must not be reported as a fault: '.$e->getMessage());
        }
    }
}
