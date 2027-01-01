class NewObjectFixture {
    static function create(first, second):NewObjectValue {
        return new NewObjectValue(first, second);
    }

    static function withoutArguments():NewObjectValue {
        return new NewObjectValue();
    }
}
