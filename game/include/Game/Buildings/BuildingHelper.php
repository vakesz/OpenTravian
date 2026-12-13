<?php

namespace Game\Buildings;

use Core\Config;
use Core\Database\DB;
use Game\Formulas;
use Game\Gid;
use Game\Slot;
use Game\Tribes;
use Game\UserId;
use Model\ArtefactsModel;
use Model\WonderOfTheWorldModel;
use function getCustom;

class BuildingHelper
{
    // @return:
    //  1: can be build
    //  0: available soon
    // -1: can not be build
    /** A village is a harbor village for good once settled on an abandoned shore (wdata.shore). */
    public function isShoreVillage(int $kid): bool
    {
        return (int)DB::getInstance()->fetchScalar("SELECT shore FROM wdata WHERE id=?", $kid) === 1;
    }

    /**
     * @param bool $isMaster
     * @param bool $shore
     */
    public function canCreateNewBuild($capital, $tribe, $item_id, $buildings, $isMaster = FALSE, $shore = FALSE): int
    {
        $buildingMetaData = Formulas::$data['buildings'];
        if (!isset($buildingMetaData[$item_id - 1])) {
            return -1;
        }
        $buildMetadata = $buildingMetaData[$item_id - 1];
        // Buildings retired by the current ruleset are not buildable.
        if (($buildMetadata['req']['version'] ?? null) === '3-') {
            return -1;
        }
        if (isset($buildMetadata['req']['capital'])) {
            if ($buildMetadata['req']['capital'] == -1 && $capital) {
                return -1;
            } else if ($buildMetadata['req']['capital'] == 1 && !$capital) {
                return -1;
            }
        }
        if (!empty($buildMetadata['req']['shore']) && !$shore) {
            return -1;
        }
        if (isset($buildMetadata['req']['races']) && !in_array((int)$tribe, $buildMetadata['req']['races'], true)) {
            return -1;
        }
        if (isset($buildMetadata['req']['race'])) {
            if ($tribe <> $buildMetadata['req']['race'] && !($item_id == Gid::CITY_WALL && $tribe == Tribes::NATARS)) {
                return -1;
            }
        }
        $alreadyBuilt = FALSE;
        $alreadyBuiltWithMaxLevel = FALSE;
        foreach ($buildings as $villageBuild) {
            $villageBuild['item_id'] = (int)$villageBuild['item_id'];
            $villageBuild['level'] = (int)$villageBuild['level'];
            if ($villageBuild['item_id'] == $item_id) {
                $alreadyBuilt = $isMaster ? $villageBuild['level'] > 0 : TRUE;
                if ($villageBuild['level'] == Formulas::buildingMaxLvl($item_id, $capital)) {
                    $alreadyBuiltWithMaxLevel = TRUE;
                    break;
                }
            }
        }
        if ($alreadyBuilt) {
            $multi = FALSE;
            if (isset($buildMetadata['req']) && isset($buildMetadata['req']['multi'])) {
                $multi = $buildMetadata['req']['multi'] == 'true';
            }
            if (!$multi) {
                return -1;
            } else {
                if (!$alreadyBuiltWithMaxLevel) {
                    return -1;
                }
                if ($item_id == Gid::TRAPPER && Config::getProperty("game", "maxTrapperCount") > 0) {
                    $count = 0;
                    foreach ($buildings as $villageBuild) {
                        if ($villageBuild['item_id'] == $item_id) {
                            $count++;
                        }
                    }
                    if ($count >= Config::getProperty("game", "maxTrapperCount")) {
                        return -1;
                    }
                }
            }
        }
        if (isset($buildMetadata['breq'])) {
            foreach ($buildMetadata['breq'] as $req_item_id => $level) {
                if ($level == -1) {
                    foreach ($buildings as $villageBuild) {
                        $villageBuild['item_id'] = (int)$villageBuild['item_id'];
                        if ($villageBuild['item_id'] == $req_item_id) {
                            return -1;
                        }
                    }
                }
            }
            foreach ($buildMetadata['breq'] as $req_item_id => $level) {
                if ($level == -1) {
                    continue;
                }
                $result = FALSE;
                foreach ($buildings as $villageBuild) {
                    if (($villageBuild['item_id'] == $req_item_id && $villageBuild['level'] >= $level) || $req_item_id == Gid::WONDER_OF_THE_WORLD) {
                        $result = TRUE;
                        break;
                    }
                }
                if (!$result) {
                    return 0;
                }
            }
        }

        return 1;
    }

    // @return:
    // 0: no dependencies needed
    // 1: need to increase crop production
    // 2: need to increase warehouse level
    // 22: create warehouse
    // 3: need to increase granny level
    // 33: create granny
    //crop production contains free crop! (CROP + $upkeep - $cropLoading - $cropLoadingMaster)
    /**
     * @param (float|int) $cropProduction
     * @param float|null $baseCrop field, oasis, mill and bakery crop per hour, without the hero or the +25% bonus
     */
    public function checkDependencies($item_id, $level, $natar, $cropProduction, $maxstore, $maxcrop, $baseCrop = null): int
    {
        $currentPop = $level > 1 ? Formulas::buildingCropConsumption($item_id, $level - 1) : 0;
        $deltaPop = Formulas::buildingCropConsumption($item_id, $level) - $currentPop;
        if (getGame("starvation") && !$natar && (int)$item_id !== Gid::CROPLAND && (int)$item_id !== Gid::WONDER_OF_THE_WORLD) {
            $base = $baseCrop === null ? 0.0 : (float)$baseCrop;
            $raisesCrop = in_array((int)$item_id, [Gid::GRAIN_MILL, Gid::BAKERY], true) && (0.05 * $base) > $deltaPop;
            $firstMainBuilding = (int)$item_id === Gid::MAIN_BUILDING && (int)$level === 1;
            $earlyStorage = in_array((int)$item_id, [Gid::WAREHOUSE, Gid::GRANARY, Gid::MAIN_BUILDING], true) && (int)$level <= 10 && $base >= 276;
            if (!$raisesCrop && !$firstMainBuilding && !$earlyStorage && ($cropProduction - $deltaPop) < 1) {
                return 1;
            }
        }
        $costs = Formulas::buildingUpgradeCosts($item_id, $level);
        if ($costs[0] > $maxstore || $costs[1] > $maxstore || $costs[2] > $maxstore) {
            if ($maxstore <= Formulas::storeCAP(0)) {
                return 22;
            }
            return 2;
        }
        if ($costs[3] > $maxcrop) {
            if ($maxcrop <= Formulas::storeCAP(0)) {
                return 33;
            }

            return 3;
        }

        return 0;
    }
    // @return:
    // 0: nothing needed
    // 1: Great Warehouse Artifact Needed
    // 2: WW Building Plan 1 Needed
    // 3: WW Building Plan 2 Needed (in Alliance)
    public function checkArtifactDependencies($aid, $uid, $kid, $item_id, $isWW, $wwLevel): int
    {
        if($uid == UserId::NATARS){
            return 0;
        }
        if ($item_id == Gid::GREAT_WAREHOUSE || $item_id == Gid::GREAT_GRANARY) {
            if (!$isWW && ArtefactsModel::getArtifactEffectByType($uid, $kid, ArtefactsModel::ARTIFACT_GREAT_STORE) <= 0) {
                return 1;
            }
        } //great warehouse
        if ($item_id == Gid::WONDER_OF_THE_WORLD) {
            $m = new WonderOfTheWorldModel();
            if (getCustom("wwPlansEnabled")) {
                $artEffBP = $this->checkIfPlayerHasWWBuildingPlan($uid);
                if (!$artEffBP) return 2;
                if (Config::getProperty("custom", "needAllianceWWPlan")) {
                    $wwLevel = (int)$wwLevel;
                    if ($wwLevel >= 49) {
                        $artEffAllyBP = $aid == 0 ? FALSE : $this->checkIfPlayerAllianceHasWWBuildingPlan($aid, $uid);
                        if ($artEffAllyBP <= 0) {
                            return 3;
                        }
                    }
                }
                return 0;
            } else {
                return ArtefactsModel::wwPlansReleased() ? 0 : 2;
            }
        } // WW
        return 0;
    }

    public function checkIfPlayerHasWWBuildingPlan($uid): bool
    {
        $db = DB::getInstance();
        return 0 < $db->fetchScalar("SELECT COUNT(id) FROM artefacts WHERE uid=$uid AND active=1 AND type=" . ArtefactsModel::WW_PLAN . " LIMIT 1");
    }

    // Alliance configuration may also affect this value.
    public function checkIfPlayerAllianceHasWWBuildingPlan($aid, $uid): bool
    {
        if (!$aid) {
            return FALSE;
        }
        $db = DB::getInstance();
        $members = [];
        $find = $db->query("SELECT id FROM users WHERE aid=$aid AND id <> $uid");
        while ($row = $find->fetch_assoc()) {
            $members[] = $row['id'];
        }
        if (!sizeof($members)) {
            return FALSE;
        }
        $members = implode(",", $members);
        return 0 < $db->fetchScalar("SELECT COUNT(id) FROM artefacts WHERE uid IN($members) AND type=" . ArtefactsModel::WW_PLAN . " AND active=1 LIMIT 1");
    }


    public function hasPalaceAnywhere($uid): bool
    {
        $db = DB::getInstance();
        $fields = $db->query("SELECT f.* FROM fdata f, vdata v WHERE f.kid=v.kid AND v.owner=$uid");
        while ($row = $fields->fetch_assoc()) {
            for ($i = Slot::FIRST_BUILDING; $i <= Slot::LAST_BUILDING; ++$i) {
                if ($row['f' . $i . 't'] == Gid::PALACE) {
                    return TRUE;
                }
            }
        }
        return FALSE;
    }

    public function checkWarehouseDependencies($max_warehouse, $max_granny, $cost): int
    {
        if ($cost[0] > $max_warehouse || $cost[1] > $max_warehouse || $cost[2] > $max_warehouse) {
            if ($max_warehouse <= Formulas::storeCAP(0))
                return 22;
            return 2;
        }
        if ($cost[3] > $max_granny) {
            if ($max_granny <= Formulas::storeCAP(0))
                return 33;
            return 3;
        }
        return 0;
    }
}
