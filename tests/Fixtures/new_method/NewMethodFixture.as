class NewMethodFixture {
    static function namespaced(first, second):Object {
        return new newmethod.Value(first, second);
    }

    static function nestedNamespace(first, second):Object {
        return new newmethod.nested.Value(first, second);
    }

    static function namespacedWithoutArguments():Object {
        return new newmethod.Value();
    }

    static function named(first, second):Object {
        var holder:Object = {};
        holder.Ctor = function(left, right) {
            this.first = left;
            this.second = right;
            this.argumentCount = arguments.length;
        };
        holder.Ctor.prototype.marker = 77;
        var instance:Object = new holder.Ctor(first, second);
        return {instance: instance, holder: holder, ctor: holder.Ctor};
    }

    static function withoutArguments():Object {
        var holder:Object = {};
        holder.Ctor = function() {
            this.argumentCount = arguments.length;
            this.initialized = true;
        };
        holder.Ctor.prototype.marker = 77;
        var instance:Object = new holder.Ctor();
        return {instance: instance, holder: holder, ctor: holder.Ctor};
    }

    static function computed(first, second):Object {
        var holder:Object = {};
        holder.Ctor = function(left, right) {
            this.first = left;
            this.second = right;
            this.argumentCount = arguments.length;
        };
        holder.Ctor.prototype.marker = 77;
        var name:String = "Ctor";
        var instance:Object = new holder[name](first, second);
        return {instance: instance, holder: holder, ctor: holder.Ctor};
    }

    static function direct(first, second):Object {
        var ctor:Function = function(left, right) {
            this.first = left;
            this.second = right;
            this.argumentCount = arguments.length;
        };
        ctor.prototype.marker = 77;
        var instance:Object = new ctor(first, second);
        return {instance: instance, holder: {}, ctor: ctor};
    }

    static function returnsPrimitive():Object {
        var holder:Object = {};
        holder.Ctor = function() {
            this.initialized = true;
            return 42;
        };
        holder.Ctor.prototype.marker = 77;
        var instance:Object = new holder.Ctor();
        return {instance: instance, holder: holder, ctor: holder.Ctor};
    }

    static function returnsObject():Object {
        var holder:Object = {};
        holder.Ctor = function() {
            this.initialized = true;
            return {replacement: true};
        };
        holder.Ctor.prototype.marker = 77;
        var instance:Object = new holder.Ctor();
        return {instance: instance, holder: holder, ctor: holder.Ctor};
    }

    static function consecutive():Object {
        var holder:Object = {};
        holder.Ctor = function(value) {
            this.value = value;
        };
        holder.Ctor.prototype.marker = 77;
        var first:Object = new holder.Ctor(11);
        var second:Object = new holder.Ctor(22);
        return {instance: first, second: second, holder: holder, ctor: holder.Ctor};
    }

    static function missingMember(first, second):Object {
        var holder:Object = {};
        var instance:Object = new holder.Missing(first, second);
        return {instance: instance, holder: holder, after: 99};
    }

    static function missingMemberWithoutArguments():Object {
        var holder:Object = {};
        var instance:Object = new holder.Missing();
        return {instance: instance, holder: holder, after: 99};
    }

    static function missingComputedMember(first, second):Object {
        var holder:Object = {};
        var name:String = "Missing";
        var instance:Object = new holder[name](first, second);
        return {instance: instance, holder: holder, after: 99};
    }

    static function unavailableMember(ctor, first, second):Object {
        var holder:Object = {Ctor: ctor};
        var instance:Object = new holder.Ctor(first, second);
        return {instance: instance, holder: holder, after: 99};
    }

    static function unavailableDirect(ctor, first, second):Object {
        var instance:Object = new ctor(first, second);
        return {instance: instance, holder: {}, after: 99};
    }
}
