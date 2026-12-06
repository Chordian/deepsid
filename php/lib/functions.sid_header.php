<?php
/**
 * DeepSID / Functions
 *
 * SID header metadata, independent of the database and player identification.
 * Legacy fingerprint algorithm based on SIDInfoLib by Matti Hämäläinen
 * (C) 2014-2018 Tecnic Software productions (TNSP).
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 * 1. Redistributions of source code must retain the above copyright notice,
 *    this list of conditions and the following disclaimer.
 * 2. Redistributions in binary form must reproduce the above copyright notice,
 *    this list of conditions and the following disclaimer in the documentation
 *    and/or other materials provided with the distribution.
 * 3. The name of the author may not be used to endorse or promote products
 *    derived from this software without specific prior written permission.
 * THIS SOFTWARE IS PROVIDED BY THE AUTHOR "AS IS" AND ANY EXPRESS OR IMPLIED
 * WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED WARRANTIES OF
 * MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE DISCLAIMED.
 * IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR ANY DIRECT, INDIRECT, INCIDENTAL,
 * SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED TO,
 * PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA, OR PROFITS;
 * OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND ON ANY THEORY OF LIABILITY,
 * WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR
 * OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS SOFTWARE, EVEN IF
 * ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

/** Read an encoded secondary SID address. */
function sidHeaderValidAddress(int $byte): bool
{
    return ($byte & 1) === 0 && (($byte >= 0x42 && $byte <= 0x7E) ||
        ($byte >= 0xE0 && $byte <= 0xFE));
}

/** Generate v5 addresses, including the primary SID. */
function sidHeaderAddresses(int $count, int $config, int $start, bool $fmopl): array
{
    $steps = [[0x20], [0x40], [0x80], [0x100],
        [0x20, 0x60], [0x20, 0xE0], [0x100, 0x300]];
    if (!isset($steps[$config]))
        throw new InvalidArgumentException('Reserved SID address configuration.');

    $addresses = [0xD400];
    $index = 0;
    $address = 0xD400;
    while (count($addresses) < $count) {
        if (count($addresses) === 1 && sidHeaderValidAddress($start)) {
            $next = 0xD000 | ($start << 4);
        } else {
            $next = $address + $steps[$config][$index % count($steps[$config])];
            $index++;
            if ($address <= 0xD7E0 && $next > 0xD7E0)
                $next += 0x600; // Skip $D800-$DDFF, retaining the step remainder
        }
        if ($next > 0xDFE0)
            break;
        if ($fmopl && $next >= 0xDF00)
            throw new InvalidArgumentException('SID address overlaps FM OPL.');
        $addresses[] = $address = $next;
    }
    return $addresses;
}

/** Decode fixed-width or v5 variable-length metadata. */
function sidHeaderStrings(string $area, int $version): array
{
    $fields = [];
    if ($version === 5 && $area[0] !== "\0") {
        $pos = 0;
        for ($i = 0; $i < 3; $i++) {
            if ($pos >= 96)
                break;
            $end = strpos($area, "\0", $pos);
            if ($end === false && $i < 2)
                break;
            $end = $end === false ? 96 : $end;
            if ($end === $pos)
                break;
            $fields[] = substr($area, $pos, $end - $pos);
            $pos = $end;
            while ($pos < 96 && $area[$pos] === "\0")
                $pos++;
        }
    }
    if (count($fields) !== 3) {
        $fields = [];
        for ($i = 0; $i < 3; $i++)
            $fields[] = explode("\0", substr($area, $i * 32, 32), 2)[0];
    }
    return array_map(static function (string $value): string {
        // Undefined Windows-1252 bytes are replaced rather than losing the field.
        $value = str_replace(["\x81", "\x8D", "\x8F", "\x90", "\x9D"], '?', $value);
        return trim(iconv('Windows-1252', 'UTF-8', $value));
    }, $fields);
}

/** SIDInfo's old Songlengths.txt fingerprint (not whole-file MD5). */
function sidHeaderLegacyHash(string $payload, array $header, string $type, int $flags): string
{
    if ($header['loadaddr'] === 0)
        $payload = substr($payload, 2);
    $payload .= pack('v3', $header['initaddr'], $header['playaddr'], $header['subtunes']);
    for ($i = 0; $i < $header['subtunes']; $i++) {
        $bit = min($i, 31); // Match SIDInfo, including songs beyond 32
        $speed = ($type === 'RSID' || ($header['speed'] & (1 << $bit))) ? 60 : 0;
        $payload .= chr($speed);
    }
    if ((($flags >> 2) & 3) === 2)
        $payload .= chr(2);
    return md5($payload);
}

/**
 * Parse binary SID contents. Throws InvalidArgumentException on structural errors.
 * Keys follow upload_new.php conventions. Lengths is null when not embedded.
 * This is a metadata parser, not a full PSID/RSID conformance validator.
 */
function parseSIDHeader(string $file): array
{
    $size = strlen($file);
    $type = substr($file, 0, 4);
    if ($size < 0x76 || !in_array($type, ['PSID', 'RSID'], true))
        throw new InvalidArgumentException('Invalid or truncated SID header.');

    $h = unpack('nversion/ndataoffset/nloadaddr/ninitaddr/nplayaddr/nsubtunes/nstartsubtune/Nspeed', substr($file, 4, 18));
    $version = $h['version'];
    if (!in_array($version, [1, 2, 3, 4, 5, 0x4E], true))
        throw new InvalidArgumentException('Unsupported SID version.');
    $headerSize = $version === 1 ? 0x76 : 0x7C;
    $offset = $h['dataoffset'];
    if ($offset < $headerSize || $offset >= $size)
        throw new InvalidArgumentException('Invalid SID data offset.');
    if ($h['subtunes'] < 1 || $h['subtunes'] > 256 ||
        $h['startsubtune'] < 1 || $h['startsubtune'] > $h['subtunes'])
        throw new InvalidArgumentException('Invalid SID song count or start song.');

    $flags = $version === 1 ? 0 : unpack('n', substr($file, 0x76, 2))[1];
    $fmopl = $version === 5 ? ($flags >> 11) & 1 : 0;
    $config = $start = $layout = $mode = 0;
    $addresses = [0xD400];
    if ($version === 5) {
        $multi = ord($file[0x7A]);
        $count = $multi & 15;
        $config = $multi >> 4;
        $start = ord($file[0x7B]);
        if ($count === 1 || ($count === 0 && ($config || $start)))
            throw new InvalidArgumentException('Invalid single-SID configuration.');
        $addresses = sidHeaderAddresses(max(1, $count), $config, $start, (bool) $fmopl);
        $layout = ($flags >> 6) & 3;
        $mode = ($flags >> 8) & 3;
    } elseif ($version === 3 || $version === 4) {
        $second = ord($file[0x7A]);
        $third = ord($file[0x7B]);
        if (sidHeaderValidAddress($second))
            $addresses[] = 0xD000 | ($second << 4);
        if ($version === 4 && sidHeaderValidAddress($third) && $third !== $second)
            $addresses[] = 0xD000 | ($third << 4);
    }

    $lengths = null;
    $end = $size;
    if ($version === 5 && ($flags & 0x0400)) {
        $end -= $h['subtunes'] * 4;
        if ($end <= $offset)
            throw new InvalidArgumentException('Truncated SID song length table.');
        $times = [];
        for ($pos = $end; $pos < $size; $pos += 4) {
            $bcd = bin2hex(substr($file, $pos, 4));
            if (!preg_match('/^[0-9]{2}[0-5][0-9]0[0-9]{3}$/D', $bcd))
                throw new InvalidArgumentException('Invalid BCD song length.');
            $times[] = (int) substr($bcd, 0, 2).':'.substr($bcd, 2, 2).'.'.substr($bcd, 5, 3);
        }
        $lengths = implode(' ', $times);
    }
    $payload = substr($file, $offset, $end - $offset);
    if (strlen($payload) < ($h['loadaddr'] === 0 ? 3 : 1))
        throw new InvalidArgumentException('Truncated SID payload.');
    $load = $h['loadaddr'] ?: unpack('v', substr($payload, 0, 2))[1];
    [$name, $author, $released] = sidHeaderStrings(substr($file, 0x16, 96), $version);
    $clocks = ['Unknown', 'PAL 50Hz', 'NTSC 60Hz', 'PAL / NTSC'];
    $models = ['Unknown', 'MOS6581', 'MOS8580', 'MOS6581 / MOS8580'];

    return [
        'type'             => $type,
        'version'          => $version === 0x4E ? 'v4E' : $version.'.0',        
        'playertype'       => ($flags & 1) ? 'Compute! SIDPlayer MUS' : 'Normal built-in',
        'playercompat'     => ($flags & 2) ? ($type === 'RSID' ? 'C64 BASIC' : 'PlaySID') : 'C64 compatible',
        'clockspeed'       => $clocks[($flags >> 2) & 3],
        'sidmodel'         => $models[($flags >> 4) & 3],
        'dataoffset'       => $offset,
        'datasize'         => strlen($payload), // Includes load-address prefix, like SIDInfo
        'loadaddr'         => $load,
        'initaddr'         => $h['initaddr'],
        'playaddr'         => $h['playaddr'],
        'subtunes'         => $h['subtunes'],
        'startsubtune'     => $h['startsubtune'],
        'name'             => $name,
        'author'           => $author,
        'released'         => $released,
        'hash'             => $version <= 4 ? sidHeaderLegacyHash($payload, $h, $type, $flags) : '',
        'flags'            => $flags,
        'sidcount'         => count($addresses),
        'sidaddressconfig' => $config,
        'sidaddressstart'  => $start,
        'panninglayout'    => $layout,
        'panningmode'      => $mode,
        'fmopl'            => $fmopl,
        'sidaddresses'     => $addresses,
        'lengths'          => $lengths,
    ];
}
