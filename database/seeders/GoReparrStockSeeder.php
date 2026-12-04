<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Wholesaler;
use Illuminate\Database\Seeder;

class GoReparrStockSeeder extends Seeder
{
    public function run(): void
    {
        $wholesalers = [
            [
                'business_name' => 'Bénin Froid & Clim Distribution',
                'sector_zone' => 'Cotonou Centre',
                'gps_coords' => '6.3654,2.4183',
                'phone_wa' => '22997000001',
                'discount_rate' => 0.15,
                'scanner_pin' => '1122',
            ],
            [
                'business_name' => 'Quincaillerie Nokoué Pro',
                'sector_zone' => 'Akpakpa',
                'gps_coords' => '6.3702,2.4521',
                'phone_wa' => '22997000002',
                'discount_rate' => 0.15,
                'scanner_pin' => '2233',
            ],
            [
                'business_name' => 'Calavi Élec & Plomberie',
                'sector_zone' => 'Calavi/Tankpè',
                'gps_coords' => '6.4485,2.3557',
                'phone_wa' => '22997000003',
                'discount_rate' => 0.15,
                'scanner_pin' => '3344',
            ],
            [
                'business_name' => 'Godomey Auto & Méca Pièces',
                'sector_zone' => 'Godomey/Togoudo',
                'gps_coords' => '6.3921,2.3410',
                'phone_wa' => '22997000004',
                'discount_rate' => 0.15,
                'scanner_pin' => '4455',
            ],
            [
                'business_name' => 'Comptoir Haie Vive Technique',
                'sector_zone' => 'Fidjrossè/Haie Vive',
                'gps_coords' => '6.3531,2.3820',
                'phone_wa' => '22997000005',
                'discount_rate' => 0.15,
                'scanner_pin' => '5566',
            ],
            [
                'business_name' => 'Porto-Novo Supply Pièces',
                'sector_zone' => 'Porto-Novo',
                'gps_coords' => '6.4969,2.6289',
                'phone_wa' => '22997000006',
                'discount_rate' => 0.15,
                'scanner_pin' => '6677',
            ],
        ];

        $zoneMap = [];
        foreach ($wholesalers as $w) {
            $model = Wholesaler::firstOrCreate(
                ['business_name' => $w['business_name']],
                $w
            );
            $zoneMap[$w['sector_zone']] = $model->id;
        }

        $products = [
            [
                'wholesaler_id' => $zoneMap['Cotonou Centre'],
                'sku' => 'CLIM-R410-11KG',
                'name' => 'Gaz Réfrigérant R410A (Bouteille 11.3 kg)',
                'category' => 'froid',
                'brand' => 'Honeywell',
                'unit' => 'bouteille',
                'unit_price_xof' => 65000,
                'stock_qty' => 14,
                'min_threshold' => 4,
                'keywords' => 'gaz r410 r410a clim climatiseur frigo refrigerant',
                'description' => 'Bouteille neuve scellée pour split inverter et climatisation centrale.',
            ],
            [
                'wholesaler_id' => $zoneMap['Cotonou Centre'],
                'sku' => 'CLIM-COMP-15CV',
                'name' => 'Compresseur Split 1.5 CV R410A',
                'category' => 'froid',
                'brand' => 'GMCC Toshiba',
                'unit' => 'unité',
                'unit_price_xof' => 78000,
                'stock_qty' => 5,
                'min_threshold' => 2,
                'keywords' => 'compresseur moteur clim 1.5cv 1.5 cv split',
                'description' => 'Compresseur rotatif haute performance 220V.',
            ],
            [
                'wholesaler_id' => $zoneMap['Fidjrossè/Haie Vive'],
                'sku' => 'CLIM-CAPA-35UF',
                'name' => 'Condensateur de démarrage 35 µF 450V',
                'category' => 'froid',
                'brand' => 'Ducati Energia',
                'unit' => 'pièce',
                'unit_price_xof' => 4500,
                'stock_qty' => 32,
                'min_threshold' => 8,
                'keywords' => 'condensateur capa 35uf 35 microfarad demarrage clim',
                'description' => 'Condensateur permanent pour groupe extérieur climatiseur.',
            ],
            [
                'wholesaler_id' => $zoneMap['Akpakpa'],
                'sku' => 'PLOMB-MIT-LAV',
                'name' => 'Mitigeur Lavabo Inox Chromé',
                'category' => 'plomberie',
                'brand' => 'Grohe Pro',
                'unit' => 'pièce',
                'unit_price_xof' => 18500,
                'stock_qty' => 11,
                'min_threshold' => 3,
                'keywords' => 'robinet mitigeur lavabo eau salle de bain plombier',
                'description' => 'Livré avec flexibles de raccordement 3/8.',
            ],
            [
                'wholesaler_id' => $zoneMap['Calavi/Tankpè'],
                'sku' => 'PLOMB-PEX-20',
                'name' => 'Tube Multicouche Ø20 (Couronne 50m)',
                'category' => 'plomberie',
                'brand' => 'Valsir',
                'unit' => 'couronne',
                'unit_price_xof' => 32000,
                'stock_qty' => 0,
                'min_threshold' => 3,
                'keywords' => 'tuyau multicouche pex 20mm plomberie eau',
                'description' => 'Couronne de 50 mètres isolée pour eau chaude et froide.',
            ],
            [
                'wholesaler_id' => $zoneMap['Calavi/Tankpè'],
                'sku' => 'PLOMB-PVC-100',
                'name' => 'Tuyau PVC Évacuation Ø100 (Barre 4m)',
                'category' => 'plomberie',
                'brand' => 'Nicoll',
                'unit' => 'barre',
                'unit_price_xof' => 6500,
                'stock_qty' => 45,
                'min_threshold' => 10,
                'keywords' => 'tuyau pvc 100 evacuation fosse sanitaire',
                'description' => 'PVC renforcé norme NF.',
            ],
            [
                'wholesaler_id' => $zoneMap['Akpakpa'],
                'sku' => 'ELEC-DISJ-32A',
                'name' => 'Disjoncteur Modulaire 32A Bipolaire',
                'category' => 'electricite',
                'brand' => 'Schneider Electric',
                'unit' => 'pièce',
                'unit_price_xof' => 5500,
                'stock_qty' => 24,
                'min_threshold' => 5,
                'keywords' => 'disjoncteur 32a schneider tableau electrique fusible',
                'description' => 'Courbe C 6kA protection circuit climatisation/cuisine.',
            ],
            [
                'wholesaler_id' => $zoneMap['Porto-Novo'],
                'sku' => 'ELEC-CAB-25',
                'name' => 'Câble Électrique 3G2.5mm² (Rouleau 100m)',
                'category' => 'electricite',
                'brand' => 'Nexans',
                'unit' => 'rouleau',
                'unit_price_xof' => 42000,
                'stock_qty' => 7,
                'min_threshold' => 2,
                'keywords' => 'cable fil electrique 2.5 3g2.5 rouleau 100m prise',
                'description' => 'Cuivre pur souple H07V-K / U1000R2V.',
            ],
            [
                'wholesaler_id' => $zoneMap['Godomey/Togoudo'],
                'sku' => 'MECA-BATT-75AH',
                'name' => 'Batterie Auto 12V 75Ah Sans Entretien',
                'category' => 'mecanique',
                'brand' => 'Varta',
                'unit' => 'unité',
                'unit_price_xof' => 58000,
                'stock_qty' => 9,
                'min_threshold' => 3,
                'keywords' => 'batterie voiture auto 12v 75ah demarrage varta',
                'description' => 'Garantie 12 mois, borne positive à droite.',
            ],
            [
                'wholesaler_id' => $zoneMap['Godomey/Togoudo'],
                'sku' => 'MECA-PLQ-TOY',
                'name' => 'Jeu de Plaquettes de Frein Avant (Toyota Corolla/Rav4)',
                'category' => 'mecanique',
                'brand' => 'Bosch',
                'unit' => 'jeu',
                'unit_price_xof' => 19500,
                'stock_qty' => 2,
                'min_threshold' => 4,
                'keywords' => 'plaquettes frein avant toyota corolla rav4 bosch',
                'description' => 'Jeu de 4 plaquettes céramiques anti-bruit.',
            ],
            [
                'wholesaler_id' => $zoneMap['Fidjrossè/Haie Vive'],
                'sku' => 'SERR-CYL-70',
                'name' => 'Cylindre Haute Sécurité 30x40mm + 5 Clés',
                'category' => 'serrurerie',
                'brand' => 'Bricard',
                'unit' => 'kit',
                'unit_price_xof' => 22000,
                'stock_qty' => 15,
                'min_threshold' => 4,
                'keywords' => 'serrure cylindre canon porte blindee cles barillet',
                'description' => 'Anti-crochetage et anti-perçage avec carte de propriété.',
            ],
        ];

        foreach ($products as $p) {
            $product = Product::firstOrCreate(['sku' => $p['sku']], $p);
            if ($product->wasRecentlyCreated && $product->stock_qty > 0) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => 'in',
                    'quantity' => $product->stock_qty,
                    'previous_qty' => 0,
                    'new_qty' => $product->stock_qty,
                    'reason' => 'Stock initial GoRéparr V2',
                ]);
            }
        }
    }
}
