/**
 * Pure JavaScript WGS84 (Lat/Lon) to MGRS (Military Grid Reference System) Converter
 * Zero external dependencies — works 100% offline.
 */
window.MGRSConverter = (function () {
    const NUM_100K_SETS = 6;
    const SET_ORIGIN_COLUMN_LETTERS = 'AJSAJS';
    const SET_ORIGIN_ROW_LETTERS = 'AFAFAF';

    const A = 6378137.0;           // WGS84 semi-major axis
    const ECC_SQUARED = 0.00669438; // WGS84 eccentricity squared

    function degToRad(deg) {
        return deg * (Math.PI / 180.0);
    }

    function getLetterDesignator(lat) {
        if (lat >= 72 && lat <= 84) return 'X';
        if (lat >= 64 && lat < 72) return 'W';
        if (lat >= 56 && lat < 64) return 'V';
        if (lat >= 48 && lat < 56) return 'U';
        if (lat >= 40 && lat < 48) return 'T';
        if (lat >= 32 && lat < 40) return 'S';
        if (lat >= 24 && lat < 32) return 'R';
        if (lat >= 16 && lat < 24) return 'Q';
        if (lat >= 8 && lat < 16) return 'P';
        if (lat >= 0 && lat < 8) return 'N';
        if (lat >= -8 && lat < 0) return 'M';
        if (lat >= -16 && lat < -8) return 'L';
        if (lat >= -24 && lat < -16) return 'K';
        if (lat >= -32 && lat < -24) return 'J';
        if (lat >= -40 && lat < -32) return 'H';
        if (lat >= -48 && lat < -40) return 'G';
        if (lat >= -56 && lat < -48) return 'F';
        if (lat >= -64 && lat < -56) return 'E';
        if (lat >= -72 && lat < -64) return 'D';
        if (lat >= -80 && lat < -72) return 'C';
        return 'Z';
    }

    function latLonToUTM(lat, lon) {
        const longTemp = (lon + 180) - Math.floor((lon + 180) / 360) * 360 - 180;
        const latRad = degToRad(lat);
        const longRad = degToRad(longTemp);

        let zoneNumber = Math.floor((longTemp + 180) / 6) + 1;
        if (lat >= 56.0 && lat < 64.0 && longTemp >= 3.0 && longTemp < 12.0) zoneNumber = 32;
        if (lat >= 72.0 && lat < 84.0) {
            if (longTemp >= 0.0 && longTemp < 9.0) zoneNumber = 31;
            else if (longTemp >= 9.0 && longTemp < 21.0) zoneNumber = 33;
            else if (longTemp >= 21.0 && longTemp < 33.0) zoneNumber = 35;
            else if (longTemp >= 33.0 && longTemp < 42.0) zoneNumber = 37;
        }

        const longOrigin = (zoneNumber - 1) * 6 - 180 + 3;
        const longOriginRad = degToRad(longOrigin);
        const eccPrimeSquared = ECC_SQUARED / (1 - ECC_SQUARED);

        const N = A / Math.sqrt(1 - ECC_SQUARED * Math.sin(latRad) * Math.sin(latRad));
        const T = Math.tan(latRad) * Math.tan(latRad);
        const C = eccPrimeSquared * Math.cos(latRad) * Math.cos(latRad);
        const AA = Math.cos(latRad) * (longRad - longOriginRad);

        const M = A * (
            (1 - ECC_SQUARED / 4 - 3 * ECC_SQUARED * ECC_SQUARED / 64 - 5 * Math.pow(ECC_SQUARED, 3) / 256) * latRad
            - (3 * ECC_SQUARED / 8 + 3 * ECC_SQUARED * ECC_SQUARED / 32 + 45 * Math.pow(ECC_SQUARED, 3) / 1024) * Math.sin(2 * latRad)
            + (15 * ECC_SQUARED * ECC_SQUARED / 256 + 45 * Math.pow(ECC_SQUARED, 3) / 1024) * Math.sin(4 * latRad)
            - (35 * Math.pow(ECC_SQUARED, 3) / 3072) * Math.sin(6 * latRad)
        );

        const easting = 0.9996 * N * (
            AA + (1 - T + C) * Math.pow(AA, 3) / 6
            + (5 - 18 * T + T * T + 72 * C - 58 * eccPrimeSquared) * Math.pow(AA, 5) / 120
        ) + 500000.0;

        let northing = 0.9996 * (
            M + N * Math.tan(latRad) * (
                AA * AA / 2
                + (5 - T + 9 * C + 4 * C * C) * Math.pow(AA, 4) / 24
                + (61 - 58 * T + T * T + 600 * C - 330 * eccPrimeSquared) * Math.pow(AA, 6) / 720
            )
        );
        if (lat < 0) northing += 10000000.0;

        return {
            zoneNumber,
            zoneLetter: getLetterDesignator(lat),
            easting,
            northing
        };
    }

    function get100kSetForZone(i) {
        let setParm = i % NUM_100K_SETS;
        if (setParm === 0) setParm = NUM_100K_SETS;
        return setParm;
    }

    function getLetter100kID(column, row, parm) {
        const index = parm - 1;
        const colOrigin = SET_ORIGIN_COLUMN_LETTERS.charCodeAt(index);
        const rowOrigin = SET_ORIGIN_ROW_LETTERS.charCodeAt(index);

        let colInt = colOrigin + column - 1;
        let rowInt = rowOrigin + row;
        let rollover = false;

        if (colInt > 90) { colInt = colInt - 90 + 64; rollover = true; }
        if (colInt === 73 || (colOrigin < 73 && colInt > 73) || (((colInt > 73) || (colOrigin < 73)) && rollover)) colInt++;
        if (colInt === 79 || (colOrigin < 79 && colInt > 79) || (((colInt > 79) || (colOrigin < 79)) && rollover)) colInt++;
        if (colInt === 73) colInt++;
        if (colInt > 90) colInt = colInt - 90 + 64;

        rollover = false;
        if (rowInt > 86) { rowInt = rowInt - 86 + 64; rollover = true; }
        if (rowInt === 73 || (rowOrigin < 73 && rowInt > 73) || (((rowInt > 73) || (rowOrigin < 73)) && rollover)) rowInt++;
        if (rowInt === 79 || (rowOrigin < 79 && rowInt > 79) || (((rowInt > 79) || (rowOrigin < 79)) && rollover)) rowInt++;
        if (rowInt === 73) rowInt++;
        if (rowInt > 86) rowInt = rowInt - 86 + 64;

        return String.fromCharCode(colInt) + String.fromCharCode(rowInt);
    }

    function pad5(n) {
        return String(Math.floor(n)).padStart(5, '0');
    }

    /**
     * Convert WGS84 lat/lon to formatted MGRS string (e.g. "47P PR 62483 21319")
     */
    function forward(lat, lon, formatted = true) {
        if (typeof lat !== 'number' || typeof lon !== 'number' || isNaN(lat) || isNaN(lon)) {
            return '-';
        }
        if (lat < -80 || lat > 84) return 'OUT OF MGRS RANGE';

        const utm = latLonToUTM(lat, lon);
        const setParm = get100kSetForZone(utm.zoneNumber);

        const setColumn = Math.floor(utm.easting / 100000);
        const setRow = Math.floor(utm.northing / 100000) % 20;
        const sqId = getLetter100kID(setColumn, setRow, setParm);

        const easting5 = pad5(Math.round(utm.easting) % 100000);
        const northing5 = pad5(Math.round(utm.northing) % 100000);

        if (formatted) {
            return `${utm.zoneNumber}${utm.zoneLetter} ${sqId} ${easting5} ${northing5}`;
        }
        return `${utm.zoneNumber}${utm.zoneLetter}${sqId}${easting5}${northing5}`;
    }

    return { forward };
})();
