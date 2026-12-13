// QR codes in byte mode with error correction level M (ISO/IEC 18004).

// Per version 1–40: the error correction codewords in each block, and the number of blocks.
const eccLengths = [10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26,
    26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28];
const blockCounts = [1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
    17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49];

const masks = [
    (x, y) => (x + y) % 2,
    (x, y) => y % 2,
    x => x % 3,
    (x, y) => (x + y) % 3,
    (x, y) => ((x / 3 | 0) + (y / 2 | 0)) % 2,
    (x, y) => x * y % 2 + x * y % 3,
    (x, y) => (x * y % 2 + x * y % 3) % 2,
    (x, y) => ((x + y) % 2 + x * y % 3) % 2,
];

// The centres of the alignment patterns along one axis.
function alignmentCentres(version) {
    if (version === 1) return [];
    const count = (version / 7 | 0) + 2;
    const step = version === 32 ? 26 : Math.ceil((version * 4 + 4) / (count * 2 - 2)) * 2;
    const centres = [6];
    for (let centre = version * 4 + 10; centres.length < count; centre -= step) centres.splice(1, 0, centre);
    return centres;
}

// The codewords that fit between the function patterns, data and error correction together.
function codewordCount(version) {
    let modules = (16 * version + 128) * version + 64;
    if (version > 1) {
        const count = (version / 7 | 0) + 2;
        modules -= (25 * count - 10) * count - 55;
    }
    if (version > 6) modules -= 36;
    return modules >> 3;
}

// Multiplication in GF(2^8) modulo x^8 + x^4 + x^3 + x^2 + 1.
function multiply(a, b) {
    let product = 0;
    for (let bit = 7; bit >= 0; bit--) {
        product = (product << 1) ^ ((product >> 7) * 0x11d);
        if ((b >> bit) & 1) product ^= a;
    }
    return product;
}

// The Reed–Solomon generator polynomial, without its leading coefficient.
function generator(degree) {
    const terms = Array(degree).fill(0);
    terms[degree - 1] = 1;
    for (let i = 0, root = 1; i < degree; i++, root = multiply(root, 2)) {
        for (let j = 0; j < degree; j++) {
            terms[j] = multiply(terms[j], root) ^ (terms[j + 1] ?? 0);
        }
    }
    return terms;
}

function errorCorrection(data, terms) {
    const remainder = terms.map(() => 0);
    for (const codeword of data) {
        const factor = codeword ^ remainder.shift();
        remainder.push(0);
        terms.forEach((term, i) => remainder[i] ^= multiply(term, factor));
    }
    return remainder;
}

// The bits after a value, from dividing it by a generator. Protects the format and the version.
function checkBits(value, length, divisor) {
    let remainder = value;
    for (let i = 0; i < length; i++) remainder = (remainder << 1) ^ ((remainder >> (length - 1)) * divisor);
    return value << length | remainder;
}

function penalty(dark) {
    const size = dark.length;
    let points = 0;
    let count = 0;
    const lines = [...dark, ...dark.map((_, x) => dark.map(row => row[x]))];
    for (const modules of lines) {
        const line = modules.map(Number).join('');
        // Runs of five or more, and patterns that look like a finder.
        for (const run of line.match(/0{5,}|1{5,}/g) ?? []) points += run.length - 2;
        points += 40 * (`0000${line}0000`.match(/(?=00001011101|10111010000)/g) ?? []).length;
    }
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            const on = dark[y][x];
            count += on;
            if (x && y && on === dark[y][x - 1] && on === dark[y - 1][x] && on === dark[y - 1][x - 1]) points += 3;
        }
    }
    // Ten points for every five per cent that the dark share is away from half.
    return points + 10 * (Math.abs(count * 20 - size * size * 10) / (size * size) | 0);
}

// The rows of the QR code for a text. True is a dark module. The quiet zone is not included.
export function qrCode(text) {
    const bytes = new TextEncoder().encode(text);
    let version = 0;
    let capacity;
    do {
        if (++version > 40) throw new RangeError('The text is too long for a QR code.');
        capacity = codewordCount(version) - eccLengths[version - 1] * blockCounts[version - 1];
    } while (bytes.length + (version < 10 ? 2 : 3) > capacity);

    // Mode, length and text, then a terminator and padding up to the capacity.
    const bits = [];
    const append = (value, length) => {
        while (length-- > 0) bits.push((value >> length) & 1);
    };
    append(4, 4);
    append(bytes.length, version < 10 ? 8 : 16);
    for (const byte of bytes) append(byte, 8);
    append(0, Math.min(4, capacity * 8 - bits.length));
    append(0, -bits.length & 7);
    for (let pad = 0xec; bits.length < capacity * 8; pad ^= 0xfd) append(pad, 8);
    const data = Array.from({length: capacity}, (_, i) => bits.slice(i * 8, i * 8 + 8).reduce((byte, bit) => byte << 1 | bit));

    // Split the data into blocks, each with its own error correction, and interleave them.
    const eccLength = eccLengths[version - 1];
    const blockCount = blockCounts[version - 1];
    const shortLength = (codewordCount(version) / blockCount | 0) - eccLength;
    const longBlocks = codewordCount(version) % blockCount;
    const terms = generator(eccLength);
    const blocks = [];
    for (let i = 0, start = 0; i < blockCount; i++) {
        const block = data.slice(start, start += shortLength + (i >= blockCount - longBlocks));
        blocks.push({data: block, ecc: errorCorrection(block, terms)});
    }
    const codewords = [];
    for (let i = 0; i <= shortLength; i++) {
        for (const block of blocks) {
            if (i < block.data.length) codewords.push(block.data[i]);
        }
    }
    for (let i = 0; i < eccLength; i++) {
        for (const block of blocks) codewords.push(block.ecc[i]);
    }

    const size = version * 4 + 17;
    const dark = Array.from({length: size}, () => Array(size).fill(false));
    const fixed = Array.from({length: size}, () => Array(size).fill(false));
    const set = (x, y, on) => {
        if (x < 0 || y < 0 || x >= size || y >= size) return;
        dark[y][x] = Boolean(on);
        fixed[y][x] = true;
    };
    // A square of rings around a centre. The listed rings are light.
    const rings = (centreX, centreY, radius, light) => {
        for (let y = -radius; y <= radius; y++) {
            for (let x = -radius; x <= radius; x++) {
                set(centreX + x, centreY + y, !light.includes(Math.max(Math.abs(x), Math.abs(y))));
            }
        }
    };
    for (const [x, y] of [[3, 3], [size - 4, 3], [3, size - 4]]) rings(x, y, 4, [2, 4]);
    const centres = alignmentCentres(version);
    for (const x of centres) {
        for (const y of centres) {
            // The finder patterns take three of the corners.
            if (!fixed[y][x]) rings(x, y, 2, [1]);
        }
    }
    // The timing patterns run between the finder patterns.
    for (let i = 8; i < size - 8; i++) {
        set(6, i, i % 2 === 0);
        set(i, 6, i % 2 === 0);
    }
    const drawFormat = mask => {
        const format = checkBits(mask, 10, 0x537) ^ 0x5412;
        const bit = i => (format >> i) & 1;
        for (let i = 0; i < 15; i++) {
            // One copy around the top left finder, and one split between the other two.
            if (i < 8) set(8, i < 6 ? i : i + 1, bit(i));
            else set(i < 9 ? 7 : 14 - i, 8, bit(i));
            if (i < 8) set(size - 1 - i, 8, bit(i));
            else set(8, size - 15 + i, bit(i));
        }
        set(8, size - 8, true);
    };
    drawFormat(0);
    if (version > 6) {
        const information = checkBits(version, 12, 0x1f25);
        for (let i = 0; i < 18; i++) {
            const on = (information >> i) & 1;
            set(size - 11 + i % 3, i / 3 | 0, on);
            set(i / 3 | 0, size - 11 + i % 3, on);
        }
    }

    // The codewords run in a two-module column that snakes up and down from the bottom right.
    let placed = 0;
    for (let right = size - 1; right > 0; right -= 2) {
        if (right === 6) right = 5;
        for (let step = 0; step < size; step++) {
            const y = (right + 1) & 2 ? step : size - 1 - step;
            for (const x of [right, right - 1]) {
                if (fixed[y][x] || placed >= codewords.length * 8) continue;
                dark[y][x] = Boolean((codewords[placed >> 3] >> (7 - (placed & 7))) & 1);
                placed++;
            }
        }
    }

    // Keep the mask that gives the pattern which is easiest to read.
    const flip = mask => {
        for (let y = 0; y < size; y++) {
            for (let x = 0; x < size; x++) {
                if (!fixed[y][x] && !masks[mask](x, y)) dark[y][x] = !dark[y][x];
            }
        }
        drawFormat(mask);
    };
    let best = 0;
    let lowest = Infinity;
    for (let mask = 0; mask < 8; mask++) {
        flip(mask);
        const points = penalty(dark);
        if (points < lowest) [best, lowest] = [mask, points];
        flip(mask);
    }
    flip(best);
    return dark;
}
