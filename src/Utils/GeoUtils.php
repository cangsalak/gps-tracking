<?php
declare(strict_types=1);

namespace App\Utils;

/**
 * High-Precision Geospatial Calculations.
 */
class GeoUtils
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    /**
     * Calculate Haversine distance between two coordinates in meters.
     */
    public static function haversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return self::EARTH_RADIUS_METERS * $c;
    }

    /**
     * Check if a point is inside a circle geofence.
     */
    public static function isPointInCircle(float $lat, float $lon, float $centerLat, float $centerLon, float $radiusMeters): bool
    {
        return self::haversineDistance($lat, $lon, $centerLat, $centerLon) <= $radiusMeters;
    }

    /**
     * Point-in-Polygon test using the Ray-Casting algorithm.
     * $polygon is an array of [lat, lon] or [[lon, lat], ...]
     */
    public static function isPointInPolygon(float $pointLat, float $pointLon, array $polygonCoordinates): bool
    {
        $inside = false;
        $numPoints = count($polygonCoordinates);
        if ($numPoints < 3) {
            return false;
        }

        $j = $numPoints - 1;
        for ($i = 0; $i < $numPoints; $i++) {
            $vertex1 = $polygonCoordinates[$i];
            $vertex2 = $polygonCoordinates[$j];

            // Normalize coordinate representation [lat, lon]
            $lat1 = (float)$vertex1[0];
            $lon1 = (float)$vertex1[1];
            $lat2 = (float)$vertex2[0];
            $lon2 = (float)$vertex2[1];

            // Ray-casting intersection check
            if ((($lon1 > $pointLon) !== ($lon2 > $pointLon)) &&
                ($pointLat < ($lat2 - $lat1) * ($pointLon - $lon1) / ($lon2 - $lon1) + $lat1)) {
                $inside = !$inside;
            }
            $j = $i;
        }

        return $inside;
    }

    /**
     * Validate geographic coordinate bounds.
     */
    public static function isValidCoordinate(float $lat, float $lon, float $accuracy): bool
    {
        return ($lat >= -90.0 && $lat <= 90.0)
            && ($lon >= -180.0 && $lon <= 180.0)
            && ($accuracy > 0.0);
    }
}
