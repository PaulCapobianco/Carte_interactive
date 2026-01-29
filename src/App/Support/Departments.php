<?php
// site_carte_interactive_refacto/src/App/Support/Departments.php
declare(strict_types=1);

namespace App\Support;

/**
 * Référentiel des départements français métropolitains et d’outre-mer.
 * Codes : "01", "13", "971", etc.
 *
 * Cette classe fournit :
 * - un mapping statique code => libellé en majuscules ;
 * - un helper pour retrouver le libellé à partir d’un code brut ;
 * - un accès direct à la map complète.
 *
 * Elle est pensée comme une simple constante métier, sans accès base de données,
 * afin d’éviter de dupliquer ce référentiel dans plusieurs endroits du code.
 */
final class Departments
{
    /**
     * Table de correspondance code département => libellé officiel.
     *
     * Remarques :
     * - Les codes sont stockés sous forme de chaînes (préservant le padding "01").
     * - Le code "20" regroupe la Corse (2A / 2B), ce qui correspond souvent
     *   à la façon dont les codes postaux sont exploités dans les données.
     * - Les DOM/COM sont représentés par leurs codes à 3 chiffres (971, 972, etc.).
     */
    private const MAP = [
        '01'=>'AIN','02'=>'AISNE','03'=>'ALLIER','04'=>'ALPES-DE-HAUTE-PROVENCE','05'=>'HAUTES-ALPES','06'=>'ALPES-MARITIMES',
        '07'=>'ARDÈCHE','08'=>'ARDENNES','09'=>'ARIÈGE','10'=>'AUBE','11'=>'AUDE','12'=>'AVEYRON','13'=>'BOUCHES-DU-RHÔNE',
        '14'=>'CALVADOS','15'=>'CANTAL','16'=>'CHARENTE','17'=>'CHARENTE-MARITIME','18'=>'CHER','19'=>'CORRÈZE',
        '20'=>'CORSE', // couvre 2A / 2B
        '21'=>'CÔTE-D’OR','22'=>'CÔTES-D’ARMOR','23'=>'CREUSE','24'=>'DORDOGNE','25'=>'DOUBS','26'=>'DRÔME',
        '27'=>'EURE','28'=>'EURE-ET-LOIR','29'=>'FINISTÈRE','30'=>'GARD','31'=>'HAUTE-GARONNE','32'=>'GERS',
        '33'=>'GIRONDE','34'=>'HÉRAULT','35'=>'ILLE-ET-VILAINE','36'=>'INDRE','37'=>'INDRE-ET-LOIRE','38'=>'ISÈRE',
        '39'=>'JURA','40'=>'LANDES','41'=>'LOIR-ET-CHER','42'=>'LOIRE','43'=>'HAUTE-LOIRE','44'=>'LOIRE-ATLANTIQUE',
        '45'=>'LOIRET','46'=>'LOT','47'=>'LOT-ET-GARONNE','48'=>'LOZÈRE','49'=>'MAINE-ET-LOIRE','50'=>'MANCHE',
        '51'=>'MARNE','52'=>'HAUTE-MARNE','53'=>'MAYENNE','54'=>'MEURTHE-ET-MOSELLE','55'=>'MEUSE','56'=>'MORBIHAN',
        '57'=>'MOSELLE','58'=>'NIÈVRE','59'=>'NORD','60'=>'OISE','61'=>'ORNE','62'=>'PAS-DE-CALAIS','63'=>'PUY-DE-DÔME',
        '64'=>'PYRÉNÉES-ATLANTIQUES','65'=>'HAUTES-PYRÉNÉES','66'=>'PYRÉNÉES-ORIENTALES','67'=>'BAS-RHIN',
        '68'=>'HAUT-RHIN','69'=>'RHÔNE','70'=>'HAUTE-SAÔNE','71'=>'SAÔNE-ET-LOIRE','72'=>'SARTHE','73'=>'SAVOIE',
        '74'=>'HAUTE-SAVOIE','75'=>'PARIS','76'=>'SEINE-MARITIME','77'=>'SEINE-ET-MARNE','78'=>'YVELINES',
        '79'=>'DEUX-SÈVRES','80'=>'SOMME','81'=>'TARN','82'=>'TARN-ET-GARONNE','83'=>'VAR','84'=>'VAUCLUSE',
        '85'=>'VENDÉE','86'=>'VIENNE','87'=>'HAUTE-VIENNE','88'=>'VOSGES','89'=>'YONNE','90'=>'TERRITOIRE DE BELFORT',
        '91'=>'ESSONNE','92'=>'HAUTS-DE-SEINE','93'=>'SEINE-SAINT-DENIS','94'=>'VAL-DE-MARNE','95'=>'VAL-D’OISE',

        // DOM / COM
        '971'=>'GUADELOUPE','972'=>'MARTINIQUE','973'=>'GUYANE','974'=>'LA RÉUNION','975'=>'SAINT-PIERRE-ET-MIQUELON',
        '976'=>'MAYOTTE','977'=>'SAINT-BARTHÉLEMY','978'=>'SAINT-MARTIN','984'=>'TERRES AUSTRALES ET ANTARCTIQUES FRANÇAISES',
        '986'=>'WALLIS-ET-FUTUNA','987'=>'POLYNÉSIE FRANÇAISE','988'=>'NOUVELLE-CALÉDONIE',
    ];

    /**
     * Retourne le libellé officiel pour un code département donné.
     *
     * @param string $code Code département brut (ex. "1", "01", "13", "971")
     *
     * @return string|null Libellé du département ou null si inconnu
     *
     * Cette méthode :
     * - nettoie la chaîne (trim) ;
     * - pad les codes numériques d’un seul chiffre (ex. "1" => "01") ;
     * - ne gère pas les cas particuliers 2A / 2B : on suppose que, côté
     *   exploitation, ceux-ci sont ramenés à "20" quand nécessaire.
     */
    public static function getLabel(string $code): ?string
    {
        $code = \trim($code);
        if ($code === '') {
            return null;
        }

        // Normalisation : "1" -> "01"
        if (\ctype_digit($code) && \strlen($code) === 1) {
            $code = '0' . $code;
        }

        // Si le code n’est pas connu dans la map, on renvoie null plutôt qu’une valeur par défaut.
        return self::MAP[$code] ?? null;
    }

    /**
     * Retourne le mapping complet code => libellé.
     *
     * @return array<string,string> Tableau associatif du type ['01' => 'AIN', ...]
     *
     * Utile pour :
     * - construire des listes déroulantes ;
     * - effectuer des vérifications métier globales ;
     * - générer des exports ou des pages de référence.
     */
    public static function all(): array
    {
        return self::MAP;
    }
}
