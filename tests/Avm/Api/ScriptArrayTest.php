<?php

namespace Arakne\Tests\Swf\Avm\Api;

use Arakne\Swf\Avm\Api\ScriptArray;
use Arakne\Swf\Avm\Api\ScriptObject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ScriptArrayTest extends TestCase
{
    #[Test]
    public function empty()
    {
        $a = new ScriptArray();

        $this->assertSame(0, $a->length);
        $this->assertSame('[]', json_encode($a));

        $this->assertNull($a[0]);
        $this->assertNull($a->foo);
        $this->assertFalse(isset($a[0]));
        $this->assertFalse(isset($a->{0}));
    }

    #[Test]
    public function singleConstructorParameter()
    {
        $a = new ScriptArray(3);

        $this->assertSame(3, $a->length);
        $this->assertSame('[null,null,null]', json_encode($a));
    }

    #[Test]
    public function arrayConstructor()
    {
        $a = new ScriptArray(1, 2, 3);

        $this->assertSame(3, $a->length);
        $this->assertSame('[1,2,3]', json_encode($a));
        $this->assertSame(1, $a[0]);
        $this->assertSame(2, $a[1]);
        $this->assertSame(3, $a[2]);
        $this->assertTrue(isset($a[0]));
        $this->assertTrue(isset($a[1]));
        $this->assertTrue(isset($a[2]));
        $this->assertFalse(isset($a[3]));
    }

    #[Test]
    public function setLength()
    {
        $a = new ScriptArray(1, 2, 3);
        $a->length = 5;

        $this->assertSame(5, $a->length);
        $this->assertSame('[1,2,3,null,null]', json_encode($a));

        $a->length = 2;
        $this->assertSame(2, $a->length);
        $this->assertSame('[1,2]', json_encode($a));

        $a->length = 0;
        $this->assertSame(0, $a->length);
        $this->assertSame('[]', json_encode($a));
    }

    #[Test]
    public function offsetSet()
    {
        $a = new ScriptArray();

        $a[0] = 'foo';
        $a[1] = 'bar';
        $a[2] = 'baz';

        $this->assertSame(3, $a->length);
        $this->assertSame('["foo","bar","baz"]', json_encode($a));
    }

    #[Test]
    public function writingBeyondLengthExtendsArray(): void
    {
        $a = new ScriptArray();
        $a[14] = 128;
        $a[30] = 448;

        $this->assertSame(31, $a->length);
        $this->assertNull($a[0]);
        $this->assertSame(128, $a[14]);
        $this->assertNull($a[29]);
        $this->assertSame(448, $a[30]);

        $a->length = 15;

        $this->assertSame(15, $a->length);
        $this->assertSame(128, $a[14]);
        $this->assertNull($a[30]);
    }

    #[Test]
    public function unsetShouldNotModifyLength()
    {
        $a = new ScriptArray(1, 2, 3);

        unset($a[1]);

        $this->assertSame(3, $a->length);
        $this->assertSame('[1,null,3]', json_encode($a));
    }

    #[Test]
    public function integerFloatIndex()
    {
        $a = new ScriptArray();

        $a[0] = 'foo';
        $a[1.0] = 'bar';

        $this->assertSame(2, $a->length);
        $this->assertSame('["foo","bar"]', json_encode($a));

        $this->assertSame('foo', $a[0.0]);
        $this->assertSame('bar', $a[1]);
    }

    #[Test]
    public function invalidIndex()
    {
        $a = new ScriptArray();

        $a['foo'] = 'bar';
        $a[42] = 'baz';

        $values = array_fill(0, 43, null);
        $values[42] = 'baz';

        $this->assertSame(43, $a->length);
        $this->assertSame(json_encode($values + ['foo' => 'bar']), json_encode($a));

        unset($a['foo']);
        $this->assertSame(43, $a->length);
        $this->assertSame(json_encode($values), json_encode($a));

        unset($a[42]);
        $this->assertSame(43, $a->length);
        $this->assertSame(json_encode(array_fill(0, 43, null)), json_encode($a));
    }

    #[Test]
    public function castToString()
    {
        $this->assertSame('', (string) new ScriptArray());
        $this->assertSame('1,2,3', (string) new ScriptArray(1, 2, 3));
        $this->assertSame('foo,1.5', (string) new ScriptArray('foo', 1.5));
        $this->assertSame(',,', (string) new ScriptArray(3));
        $this->assertSame('1,2,3', (string) new ScriptArray(1, new ScriptArray(2, 3)));
        $this->assertSame('1,[object Object]', (string) new ScriptArray(1, new ScriptObject()));
    }

    #[Test]
    public function castToStringShouldIgnoreNonIndexedProperties()
    {
        $a = new ScriptArray(1, 2);
        $a['foo'] = 'bar';
        $a->length = 4;

        $this->assertSame('1,2,,', (string) $a);
    }

    #[Test]
    public function castToStringWithBooleans()
    {
        $this->assertSame('true,false', (string) new ScriptArray(true, false));
    }
}
