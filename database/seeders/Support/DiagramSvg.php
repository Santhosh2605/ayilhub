<?php

namespace Database\Seeders\Support;

/**
 * Generates placeholder architecture diagrams as real SVG files for the demo
 * seed, so a freshly seeded install has viewable diagrams on disk.
 * Not used at runtime — uploads come from the user.
 */
class DiagramSvg
{
    public static function make(int $variant): string
    {
        $body = match ($variant % 4) {
            0 => self::solution(),
            1 => self::integration(),
            2 => self::dataFlow(),
            default => self::network(),
        };

        return '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="780" viewBox="0 0 400 260">'
            .'<rect width="400" height="260" fill="#fbfcfe"/>'
            .self::grid()
            .$body
            .'</svg>';
    }

    private static function grid(): string
    {
        $lines = '<g opacity=".5">';

        for ($i = 0; $i < 13; $i++) {
            $x = $i * 32 + 8;
            $lines .= '<path d="M'.$x.' 0V260" stroke="#eef1f6" stroke-width="1"/>';
        }

        for ($i = 0; $i < 9; $i++) {
            $y = $i * 32 + 8;
            $lines .= '<path d="M0 '.$y.'H400" stroke="#eef1f6" stroke-width="1"/>';
        }

        return $lines.'</g>';
    }

    private static function box(float $x, float $y, float $w, float $h, string $label, string $stroke): string
    {
        return '<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="6" fill="#fff" stroke="'.$stroke.'" stroke-width="1.4"/>'
            .'<text x="'.($x + $w / 2).'" y="'.($y + $h / 2 + 3.5).'" font-size="9.5" font-weight="600" fill="#334155" '
            .'text-anchor="middle" font-family="Segoe UI,Helvetica,Arial,sans-serif">'.htmlspecialchars($label).'</text>';
    }

    private static function zone(float $x, float $y, float $w, float $h, string $label, string $fill, string $stroke, string $text): string
    {
        return '<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="8" fill="'.$fill.'" stroke="'.$stroke
            .'" stroke-width="1.2" stroke-dasharray="4 3"/>'
            .'<text x="'.($x + 8).'" y="'.($y + 14).'" font-size="8" font-weight="700" fill="'.$text
            .'" font-family="Segoe UI,Helvetica,Arial,sans-serif">'.$label.'</text>';
    }

    private static function title(string $text): string
    {
        return '<text x="16" y="24" font-size="10" font-weight="700" fill="#64748b" letter-spacing=".6" '
            .'font-family="Segoe UI,Helvetica,Arial,sans-serif">'.$text.'</text>';
    }

    /** Arrow drawn as a line plus a triangular head (no shared marker ids). */
    private static function arrow(float $x1, float $y1, float $x2, float $y2, string $color = '#94a3b8'): string
    {
        $svg = '<path d="M'.$x1.' '.$y1.'L'.$x2.' '.$y2.'" stroke="'.$color.'" stroke-width="1.4"/>';
        $angle = atan2($y2 - $y1, $x2 - $x1);
        $size = 4.2;

        $p1 = ($x2).','.($y2);
        $p2 = ($x2 - $size * cos($angle - M_PI / 7)).','.($y2 - $size * sin($angle - M_PI / 7));
        $p3 = ($x2 - $size * cos($angle + M_PI / 7)).','.($y2 - $size * sin($angle + M_PI / 7));

        return $svg.'<polygon points="'.$p1.' '.$p2.' '.$p3.'" fill="'.$color.'"/>';
    }

    private static function solution(): string
    {
        return self::title('SOLUTION ARCHITECTURE')
            .self::zone(14, 36, 372, 60, 'PRESENTATION', '#faf7ff', '#e9ddfb', '#9d7ddb')
            .self::box(28, 56, 92, 30, 'Web Portal', '#d8c9f5')
            .self::box(134, 56, 92, 30, 'Mobile App', '#d8c9f5')
            .self::box(240, 56, 92, 30, 'Admin UI', '#d8c9f5')
            .self::zone(14, 106, 372, 62, 'APPLICATION', '#f5fbff', '#d6ecfb', '#5aa8d8')
            .self::box(28, 126, 78, 30, 'API Gateway', '#c4e3f7')
            .self::box(118, 126, 78, 30, 'Auth Service', '#c4e3f7')
            .self::box(208, 126, 78, 30, 'Orders', '#c4e3f7')
            .self::box(298, 126, 78, 30, 'Billing', '#c4e3f7')
            .self::zone(14, 178, 372, 62, 'DATA', '#f3fcf8', '#cfeee1', '#44a583')
            .self::box(38, 198, 98, 30, 'SQL Cluster', '#bfe8d6')
            .self::box(152, 198, 98, 30, 'Redis Cache', '#bfe8d6')
            .self::box(266, 198, 98, 30, 'Object Store', '#bfe8d6')
            .self::arrow(74, 86, 74, 124)
            .self::arrow(180, 86, 157, 124)
            .self::arrow(286, 86, 247, 124)
            .self::arrow(67, 156, 87, 196)
            .self::arrow(157, 156, 180, 196)
            .self::arrow(247, 156, 280, 196)
            .self::arrow(337, 156, 315, 196);
    }

    private static function integration(): string
    {
        return self::title('INTEGRATION FLOW')
            .'<circle cx="200" cy="140" r="46" fill="#eff6ff" stroke="#bfdbfe" stroke-width="1.4"/>'
            .'<circle cx="200" cy="140" r="33" fill="#fff" stroke="#93c5fd" stroke-width="1.4"/>'
            .'<text x="200" y="137" font-size="10" font-weight="700" fill="#1d4ed8" text-anchor="middle" font-family="Segoe UI,sans-serif">ESB</text>'
            .'<text x="200" y="149" font-size="7.5" fill="#60a5fa" text-anchor="middle" font-family="Segoe UI,sans-serif">Message Bus</text>'
            .self::box(18, 48, 86, 28, 'CRM', '#cbd5e1')
            .self::box(154, 40, 92, 28, 'Core Ledger', '#cbd5e1')
            .self::box(296, 48, 86, 28, 'Partner API', '#cbd5e1')
            .self::box(16, 126, 86, 28, 'Identity', '#cbd5e1')
            .self::box(300, 126, 86, 28, 'Payments', '#cbd5e1')
            .self::box(14, 200, 86, 28, 'Data Lake', '#cbd5e1')
            .self::box(154, 212, 92, 28, 'Notification', '#cbd5e1')
            .self::box(300, 200, 86, 28, 'Reporting', '#cbd5e1')
            .self::arrow(78, 76, 166, 112, '#93c5fd')
            .self::arrow(200, 68, 200, 93, '#93c5fd')
            .self::arrow(318, 76, 234, 112, '#93c5fd')
            .self::arrow(102, 140, 152, 140, '#93c5fd')
            .self::arrow(246, 140, 298, 140, '#93c5fd')
            .self::arrow(72, 200, 170, 172, '#93c5fd')
            .self::arrow(200, 186, 200, 210, '#93c5fd')
            .self::arrow(326, 200, 232, 170, '#93c5fd')
            .'<text x="118" y="96" font-size="7" fill="#94a3b8" font-family="Segoe UI,sans-serif">REST</text>'
            .'<text x="262" y="134" font-size="7" fill="#94a3b8" font-family="Segoe UI,sans-serif">SOAP</text>'
            .'<text x="112" y="136" font-size="7" fill="#94a3b8" font-family="Segoe UI,sans-serif">SAML</text>';
    }

    private static function dataFlow(): string
    {
        return self::title('DATA FLOW PIPELINE')
            .self::box(18, 54, 74, 34, 'Devices', '#cbd5e1')
            .self::box(18, 104, 74, 34, 'ERP', '#cbd5e1')
            .self::box(18, 154, 74, 34, 'Logs', '#cbd5e1')
            .'<rect x="118" y="96" width="80" height="52" rx="6" fill="#f0fdf9" stroke="#a7e8d2" stroke-width="1.4"/>'
            .'<text x="158" y="126" font-size="9.5" font-weight="600" fill="#0f766e" text-anchor="middle" font-family="Segoe UI,sans-serif">Kafka</text>'
            .self::box(224, 54, 78, 34, 'Stream ETL', '#cbd5e1')
            .self::box(224, 112, 78, 34, 'Batch ETL', '#cbd5e1')
            .self::zone(222, 170, 162, 62, 'WAREHOUSE', '#f7faff', '#dbe6f5', '#7f94b5')
            .self::box(230, 190, 70, 30, 'Bronze', '#dbe6f5')
            .self::box(308, 190, 68, 30, 'Gold', '#dbe6f5')
            .self::box(324, 54, 60, 34, 'BI', '#cbd5e1')
            .self::arrow(92, 71, 116, 110, '#6ee7b7')
            .self::arrow(92, 121, 116, 121, '#6ee7b7')
            .self::arrow(92, 171, 116, 134, '#6ee7b7')
            .self::arrow(198, 112, 222, 73, '#6ee7b7')
            .self::arrow(198, 128, 222, 128, '#6ee7b7')
            .self::arrow(263, 146, 263, 188)
            .self::arrow(300, 205, 306, 205)
            .self::arrow(342, 188, 348, 90);
    }

    private static function network(): string
    {
        return self::title('NETWORK TOPOLOGY')
            .self::zone(14, 36, 372, 56, 'DMZ', '#fff8f0', '#fae3c6', '#d0974a')
            .self::box(40, 54, 96, 30, 'Edge Firewall', '#f5d6ab')
            .self::box(152, 54, 96, 30, 'Load Balancer', '#f5d6ab')
            .self::box(264, 54, 96, 30, 'Reverse Proxy', '#f5d6ab')
            .self::zone(14, 102, 372, 60, 'CORE VLAN 10', '#f6f7fb', '#e2e6ef', '#8a93a8')
            .self::box(32, 122, 78, 30, 'App Node 1', '#dfe3ec')
            .self::box(122, 122, 78, 30, 'App Node 2', '#dfe3ec')
            .self::box(212, 122, 78, 30, 'App Node 3', '#dfe3ec')
            .self::box(302, 122, 74, 30, 'Mgmt', '#dfe3ec')
            .self::zone(14, 172, 372, 68, 'SECURE VLAN 20', '#f5f8ff', '#dde6fa', '#7e90c4')
            .self::box(44, 194, 94, 32, 'DB Primary', '#d3ddf7')
            .self::box(154, 194, 94, 32, 'DB Replica', '#d3ddf7')
            .self::box(264, 194, 94, 32, 'Backup Vault', '#d3ddf7')
            .self::arrow(88, 84, 71, 120)
            .self::arrow(200, 84, 161, 120)
            .self::arrow(312, 84, 251, 120)
            .self::arrow(71, 152, 91, 192)
            .self::arrow(161, 152, 180, 192)
            .self::arrow(251, 152, 290, 192)
            .self::arrow(138, 210, 152, 210, '#cbd5e1')
            .self::arrow(248, 210, 262, 210, '#cbd5e1');
    }
}
