<?php

declare(strict_types=1);

namespace Model;

use Core\Config;
use Core\Database\DB;
use Core\Time;
use Game\Buildings\BuildingHelper;
use Game\Formulas;
use Game\Gid;
use Game\GoldHelper;
use Game\ResourcesHelper;
use Game\Slot;
use Game\Tribes;

use function logError;

class MasterBuilder
{
    /**
     * Starts a queued master-builder order once its worker and resources are free.
     *
     * @param array<string, mixed> $row building_upgrade row
     */
    public function process(array $row): void
    {
        $db = DB::getInstance();
        ResourcesHelper::updateVillageResources((int) $row['kid'], true);
        $village = $db->query("SELECT capital, upkeep, isWW, pop, owner, kid, wood, woodp, clay, clayp, iron, ironp, crop, cropp, maxstore, maxcrop, lastmupdate FROM vdata WHERE kid={$row['kid']}");
        if (!$village->num_rows) {
            $db->query("DELETE FROM building_upgrade WHERE kid={$row['kid']}");
            //logError("MasterBuilder: Village does not exist.");
            return;
        }
        $village = $village->fetch_assoc();
        $player = $db->query("SELECT aid, race, gift_gold, bought_gold, plus FROM users WHERE id={$village['owner']} LIMIT 1");
        if (!$player->num_rows) {
            $db->query("DELETE FROM building_upgrade WHERE kid={$row['kid']}");
            //logError("MasterBuilder: Player does not exist.");
            return;
        }
        $player = $player->fetch_assoc();
        $buildings = $this->sortBuildings((int) $row['kid']);
        $item_id = $buildings['buildings'][$row['building_field']]['item_id'];
        $level = $buildings['buildings'][$row['building_field']]['level'] + 1;
        $level += (int)$db->fetchScalar("SELECT COUNT(id) FROM building_upgrade WHERE isMaster=0 AND building_field={$row['building_field']} AND kid={$row['kid']}");
        $costs = Formulas::buildingUpgradeCosts($item_id, $level);
        $workers = $this->isWorkersBusy((int) $player['race'],
            $player['plus'] >= time(),
            (int) $row['kid'],
            $row['building_field'] <= Slot::LAST_FIELD,
            $item_id == Gid::WONDER_OF_THE_WORLD);
        if ($workers['isBusy']) {
            //logError("MasterBuilder: Workers were busy.");
            return;
        }
        //ignore  ww here
        if ($item_id <> Gid::WONDER_OF_THE_WORLD) {
            if (!$this->isResourcesAvailable($village, $costs)) {
                //maybe a server lag!
                //logError("MasterBuilder: Resources not available.");
                return;
            }
        }
        if (!$db->begin_transaction()) {
            logError('MasterBuilder: Unable to start scheduled build transaction.');
            return;
        }

        $gold = 0;
        if ($item_id <> Gid::WONDER_OF_THE_WORLD) {
            $gold = Config::getInstance()->gold->masterBuilderGold;
            if (($player['gift_gold'] + $player['bought_gold']) < $gold) {
                $db->rollback();
                return;
            }
        }

        try {
            $changed = 'The queued build or its Gold debit changed before it could be processed.';
            if ($item_id <> Gid::WONDER_OF_THE_WORLD && $gold > 0 && !GoldHelper::decreaseGold($village['owner'], $gold, true)) {
                throw new \RuntimeException($changed);
            }
            $dequeued = $db->query("DELETE FROM building_upgrade WHERE id={$row['id']} AND isMaster=1");
            $dequeuedRows = $db->affectedRows();
            if ($dequeued === false || $dequeuedRows !== 1) {
                throw new \RuntimeException($changed);
            }

            $kid = (int) $row['kid'];
            $commence = $this->getLastCommence($kid, (int)$row['building_field'], (int)$player['race']);
            $commence += Formulas::buildingUpgradeTime($item_id, $level, $buildings['mainBuildingLevel'], $village['isWW']);
            if ($db->query("INSERT INTO building_upgrade (`kid`, `building_field`, `isMaster`, start_time, `commence`) VALUES ({$row['kid']},{$row['building_field']},0," . time() . ",$commence)") === false) {
                throw new \RuntimeException('Could not create the scheduled build.');
            }
            if ($item_id <> Gid::WONDER_OF_THE_WORLD) {
                $deducted = $db->query(
                    "UPDATE vdata SET wood=wood-{$costs[0]}, clay=clay-{$costs[1]}, iron=iron-{$costs[2]}, crop=crop-{$costs[3]}"
                    . " WHERE kid={$row['kid']} AND wood>={$costs[0]} AND clay>={$costs[1]} AND iron>={$costs[2]} AND crop>={$costs[3]}"
                );
                if ($deducted === false || $db->affectedRows() !== 1) {
                    throw new \RuntimeException('The required resources changed before the scheduled build could start.');
                }
            }
            if (!$db->commit()) {
                throw new \RuntimeException('Could not commit the scheduled build.');
            }
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            logError('MasterBuilder: ' . $exception->getMessage());
        }
    }

    private function getLastCommence(int $kid, int $field, int $race): int
    {
        [$min, $max] = $race == Tribes::ROMANS ? ($field <= Slot::LAST_FIELD ? [Slot::FIRST_FIELD, Slot::LAST_FIELD] : [Slot::FIRST_BUILDING, Slot::WONDER]) : [0, Slot::WONDER];
        $commence = (int)DB::getInstance()->fetchScalar("SELECT MAX(commence) FROM building_upgrade WHERE kid=$kid AND isMaster=0 AND building_field BETWEEN $min AND $max");

        return max(time(), $commence);
    }

    /**
     * @return array{buildings: array<int, array{item_id: int, level: int}>, mainBuildingLevel: int}
     */
    private function sortBuildings(int $kid): array
    {
        $db = DB::getInstance();
        $buildings_db = $db->query("SELECT * FROM fdata WHERE kid={$kid}")->fetch_assoc() ?? [];
        $whole_village_buildings = [];
        $mainBuildingLevel = 0;
        for ($i = Slot::FIRST_FIELD; $i <= Slot::LAST; $i++) {
            $whole_village_buildings[$i] = [
                'item_id' => (int) ($buildings_db['f' . $i . 't'] ?? 0),
                'level'   => (int) ($buildings_db['f' . $i] ?? 0),
            ];
            if ($whole_village_buildings[$i]['item_id'] == Gid::MAIN_BUILDING) {
                $mainBuildingLevel = $whole_village_buildings[$i]['level'];
            }
        }
        $whole_village_buildings[99] = [
            'item_id' => (int) ($buildings_db['f99t'] ?? 0),
            'level'   => (int) ($buildings_db['f99'] ?? 0),
        ];
        return [
            'buildings'         => $whole_village_buildings,
            'mainBuildingLevel' => $mainBuildingLevel,
        ];
    }

    /**
     * @return array{fieldsNum: int, buildsNum: int, isBusy: bool, isPlusUsed: bool}
     */
    private function isWorkersBusy(int $race, bool $hasPlus, int $kid, bool $isField, bool $isWW): array
    {
        $db = DB::getInstance();
        $workers = ['fieldsNum' => 0, 'buildsNum' => 0];
        $stmt = $db->query("SELECT building_field FROM building_upgrade WHERE isMaster=0 AND kid=$kid");
        while ($row = $stmt->fetch_assoc()) {
            ++$workers[$row['building_field'] <= Slot::LAST_FIELD ? 'fieldsNum' : 'buildsNum'];
        }
        $maxTasks = $hasPlus ? 2 : 1; //its with wonder
        if ($isWW) {
            $maxTasks = 2;
        }
        if ($race == Tribes::ROMANS) {
            return [
                'fieldsNum'  => $workers['fieldsNum'],
                'buildsNum'  => $workers['buildsNum'],
                'isBusy'     => (($isField) ? ($workers['fieldsNum'] >= $maxTasks) : ($workers['buildsNum'] >= $maxTasks)) || ($workers['fieldsNum'] + $workers['buildsNum']) >= 3,
                'isPlusUsed' => $hasPlus && ($isField ? ($workers['fieldsNum'] > 0) : ($workers['buildsNum'] > 0)),
            ];
        }
        return [
            'fieldsNum'  => $workers['fieldsNum'],
            'buildsNum'  => $workers['buildsNum'],
            'isBusy'     => ($workers['buildsNum'] + $workers['fieldsNum']) >= $maxTasks,
            'isPlusUsed' => $hasPlus && ($workers['buildsNum'] + $workers['fieldsNum']) > 0,
        ];
    }

    /**
     * @param array<string, mixed> $current_resources vdata row
     * @param array<int, int|float> $costs wood, clay, iron, crop
     */
    private function isResourcesAvailable(array $current_resources, array $costs): bool
    {
        $current_resources = [
            (float) $current_resources['wood'],
            (float) $current_resources['clay'],
            (float) $current_resources['iron'],
            (float) $current_resources['crop'],
        ];
        foreach ($costs as $k => $v) {
            if ($v > floor($current_resources[$k])) {
                return false;
            }
        }

        return true;
    }

    public function updateCommence(int $kid, bool $update = true, bool $simple = false): bool
    {
        $maxTime = time() + 100 * Time::DAY;
        $helper = new BuildingHelper();
        $db = DB::getInstance();
        $masterBuilders = $db->query("SELECT * FROM building_upgrade WHERE isMaster=1 AND kid={$kid} ORDER BY id");
        if (!$masterBuilders->num_rows) {
            return false;
        }
        $village = $db->query("SELECT capital, upkeep, isWW, pop, owner, kid, wood, woodp, clay, clayp, iron, ironp, crop, cropp, maxstore, maxcrop, lastmupdate FROM vdata WHERE kid=$kid");
        if (!$village->num_rows) {
            return false;
        }
        $village = $village->fetch_assoc();
        $player = $db->query("SELECT aid, race, plus FROM users WHERE id={$village['owner']} LIMIT 1");
        if (!$player->num_rows) {
            return false;
        }
        if ($update) {
            ResourcesHelper::updateVillageResources($kid, $simple);
            // The accrual above rewrote stock and production rates; re-read the row so the commence ETA
            // below is computed from the same figures the game settled resources with, not the stale snapshot.
            $village = $db->query("SELECT capital, upkeep, isWW, pop, owner, kid, wood, woodp, clay, clayp, iron, ironp, crop, cropp, maxstore, maxcrop, lastmupdate FROM vdata WHERE kid=$kid");
            if (!$village->num_rows) {
                return false;
            }
            $village = $village->fetch_assoc();
        }
        $player = $player->fetch_assoc();
        $buildings = $this->sortBuildings($kid);
        if (!$village['isWW']) {
            $wwLevel = -1;
        } else {
            $onLoadLevels = (int)$db->fetchScalar("SELECT COUNT(id) FROM building_upgrade WHERE isMaster=0 AND building_field=99 AND kid=$kid");
            $wwLevel = $buildings['buildings'][99]['level'] + (int)$onLoadLevels;
        }
        $previous_commence = 0;
        $queryBatch = [];
        while ($row = $masterBuilders->fetch_assoc()) {
            $item_id = $buildings['buildings'][$row['building_field']]['item_id'];
            $level = $buildings['buildings'][$row['building_field']]['level'] + 1;
            $level += (int)$db->fetchScalar("SELECT COUNT(id) FROM building_upgrade WHERE isMaster=0 AND building_field={$row['building_field']} AND kid=$kid");
            $commence = time() + $previous_commence;
            if ($level > Formulas::buildingMaxLvl($item_id, $village['capital'])) {
                $this->deleteProcess($row['id'], $kid, $row['building_field'], $level);
                continue;
            }
            if ($row['building_field'] > Slot::LAST_FIELD && $level == 1 && $helper->canCreateNewBuild($village['capital'],
                    $player['race'],
                    $item_id,
                    $buildings['buildings'],
                    true,
                    $item_id == Gid::HARBOR && $helper->isShoreVillage((int)$kid)) <> 1) {
                $this->deleteProcess($row['id'], $kid, $row['building_field'], $level);
                continue;
            }
            if ($helper->checkArtifactDependencies($player['aid'],
                    $village['owner'],
                    $kid,
                    $item_id,
                    $village['isWW'],
                    $wwLevel) <> 0) {
                $this->deleteProcess($row['id'], $kid, $row['building_field'], $level);
                continue;
            }
            $cropGate = ResourcesHelper::legendsCropGate((int)$row['kid'], $this->getCropLoading($row['kid'], $village['isWW'], $buildings['buildings']));
            if ($helper->checkDependencies($item_id,
                    $level,
                    $village['isWW'],
                    $cropGate['free'],
                    $village['maxstore'],
                    $village['maxcrop'],
                    $cropGate['base']) <> 0) {
                $this->deleteProcess($row['id'], $kid, $row['building_field'], $level);
                continue;
            }
            $workers = $this->isWorkersBusy((int) $player['race'],
                $player['plus'] >= time(),
                (int) $row['kid'],
                $item_id <= Gid::LAST_RESOURCE_FIELD,
                $item_id == Gid::WONDER_OF_THE_WORLD);
            if ($workers['isBusy']) {
                $end_time = $db->fetchScalar("SELECT commence FROM building_upgrade WHERE isMaster=0 AND kid={$row['kid']} ORDER BY commence ASC LIMIT 1");
                if ($end_time > $commence) {
                    $commence += (int)$end_time - time();
                }
            }
            //ignore WW here cuz it's not actually master and we got the resources first.
            if ($item_id <> Gid::WONDER_OF_THE_WORLD) {
                $cost = Formulas::buildingUpgradeCosts($item_id, $level);
                if (!$this->isResourcesAvailable($village, $cost)) {
                    $commence += $this->calcualteAvailable($village, $cost);
                }
            }
            if ($commence <> $row['commence']) {
                // check outrange
                if($commence > $maxTime)
                    $commence = $maxTime;
                $queryBatch[] = "UPDATE building_upgrade SET commence={$commence} WHERE id={$row['id']}";
            }
            $previous_commence += $commence - time();
        }
        foreach ($queryBatch as $query) {
            $db->query($query);
        }

        return true;
    }

    private function deleteProcess(int|string $processId, int $wid, int|string $building_field, int $level): mixed
    {
        $db = DB::getInstance();
        if ($level == 1 && $building_field > Slot::LAST_FIELD && $building_field < Slot::WONDER) {
            $db->query("UPDATE fdata SET f{$building_field}t=0 WHERE kid=" . $wid);
        }

        return $db->query("DELETE FROM building_upgrade WHERE id=" . $processId);
    }

    /**
     * @param array<int, array{item_id: int, level: int}> $buildings
     */
    private function getCropLoading(int|string $kid, mixed $isWW, array $buildings): int|float
    {
        $db = DB::getInstance();
        $upgrades = $db->query("SELECT building_field FROM building_upgrade WHERE isMaster=0 AND kid=" . $kid);
        if (!$upgrades->num_rows) {
            return 0;
        }
        $cu = 0;
        $tmp = [];
        while ($row = $upgrades->fetch_assoc()) {
            if (!isset($tmp[$row['building_field']])) {
                $tmp[$row['building_field']] = 0;
            }
            ++$tmp[$row['building_field']];
            $level = $buildings[$row['building_field']]['level'] + $tmp[$row['building_field']];
            $cu += Formulas::buildingCropConsumption($buildings[$row['building_field']]['item_id'], $level, $isWW);
        }

        return $cu;
    }

    /**
     * @param array<string, mixed> $data vdata row
     * @param array<int, int|float> $costs
     */
    private function calcualteAvailable(array $data, array $costs): float
    {
        $curRes = [(float) $data['wood'], (float) $data['clay'], (float) $data['iron'], (float) $data['crop']];
        // Net crop: population and troops eat from the gross production — the same figure
        // ResourcesHelper::updateVillageResources and Starvation accrue crop with.
        $curProd = [
            (float) $data['woodp'],
            (float) $data['clayp'],
            (float) $data['ironp'],
            (float) $data['cropp'] - (float) $data['pop'] - (float) $data['upkeep'],
        ];
        $caps = [(float) $data['maxstore'], (float) $data['maxstore'], (float) $data['maxstore'], (float) $data['maxcrop']];

        return self::resourcesEtaSeconds($curRes, $costs, $curProd, $caps);
    }

    /** Horizon used when a cost cannot be reached at the current rates; updateCommence clamps commence to it. */
    public const UNREACHABLE_ETA_SECONDS = 100 * Time::DAY;

    /**
     * Seconds until every cost is covered by stock plus production at the given hourly rates.
     *
     * A deficient resource whose rate is not positive (minus crop: cropp − pop − upkeep ≤ 0) never reaches
     * its cost at current rates, and neither does a cost above the storage cap; both return
     * UNREACHABLE_ETA_SECONDS instead of a guessed finite delay. Starvation may later kill troops and lift
     * upkeep, but that path depends on troop rows beyond this vdata snapshot, so it is not modelled here —
     * process() re-checks actual resources before starting a build, so no build can start early on this ETA.
     *
     * @param array<int, int|float> $stock current wood/clay/iron/crop
     * @param array<int, int|float> $costs wood/clay/iron/crop costs
     * @param array<int, int|float> $perHour hourly production (net for crop)
     * @param array<int, int|float> $caps storage caps per resource; a non-positive cap means uncapped
     */
    public static function resourcesEtaSeconds(array $stock, array $costs, array $perHour, array $caps = []): int
    {
        $eta = 0;
        for ($i = 0; $i < 4; ++$i) {
            $cost = $costs[$i] ?? 0;
            if ($cost <= floor((float)($stock[$i] ?? 0))) {
                continue;
            }
            $cap = (float)($caps[$i] ?? 0);
            $rate = (float)($perHour[$i] ?? 0);
            if ($cap > 0 && $cost > $cap) {
                return self::UNREACHABLE_ETA_SECONDS;
            }
            if ($rate <= 0.0) {
                return self::UNREACHABLE_ETA_SECONDS;
            }
            $eta = max($eta, (int) floor(($cost - floor((float)($stock[$i] ?? 0))) / $rate * Time::HOUR));
        }

        return $eta;
    }
}
