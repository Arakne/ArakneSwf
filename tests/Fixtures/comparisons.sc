.flash filename="comparisons.swf" bbox=1x1 fps=50 version=7

# Compile with: swfc comparisons.sc
# SWF 7 edge cases follow Ruffle's AVM1 value conversions:
# https://github.com/ruffle-rs/ruffle/blob/master/core/src/avm1/value.rs
# Less2 can return undefined for NaN (represented by PHP null here).
.frame 1
    .action:
        result = left < right;
        after_operations = 99;
    .end

.frame 2
    .action:
        result = left == right;
        after_operations = 99;
    .end

.frame 3
    .action:
        result = !left;
        after_operations = 99;
    .end
.end
