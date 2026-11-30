<?php
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redirect;

use App\Models\BOMDetails;
use App\Models\ConfigurableDoorFormula;
use App\Models\Color;
use App\Models\SelectedColor;
use App\Models\Item;
use App\Models\ItemMaster;
use App\Models\ScreenGlassType;
use App\Models\Customer;
use App\Models\Option;
use App\Models\LippingSpecies;
use App\Models\SelectedLippingSpecies;
use App\Models\SelectedIntumescentSeals2;
use App\Models\SettingIntumescentSeals2;
use App\Models\CompanyQuotationCounter;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Company;
use App\Models\Architect;
use App\Models\AddIronmongery;
use App\Models\Project;
use App\Models\BOMSetting;
use App\Models\DoorFrameConstruction;
use App\Models\QuotationVersion;
use App\Models\BOMCalculation;
use App\Models\ScreenBOMCalculation;
use App\Models\IronmongeryInfoModel;
use App\Models\SelectedLippingSpeciesItems;
use App\Models\LippingSpeciesItems;
use App\Models\SelectedOption;
use App\Models\SettingCurrency;
use App\Models\DoorDimension;
use App\Models\SelectedIronmongery;
use App\Models\GeneralLabourCost;
use App\Models\SelectedDoordimension;
use App\Models\DoorLeafFacing;
use App\Models\GlazingSystem;
use App\Models\IntumescentSealColor;
use App\Models\Accoustics;
use App\Models\GlassType;
use App\Models\SelectedGlassType;
use App\Models\SelectedGlazingSystem;
use App\Models\SelectedIntumescentSealColor;
use App\Models\SelectedAccoustics;
use App\Models\SelectedDoorLeafFacing;
use App\Models\SelectedArchitraveType;
use App\Models\ArchitraveType;
use App\Models\SideScreenItem;
use App\Models\SideScreenItemMaster;
use App\Models\BomGeneralLabourCost;
use App\Models\ScreenGlazingType;
use Carbon\Carbon;
use App\Models\{NonConfigurableItems,NonConfigurableItemStore};

function nonConfigurableItem($Id,$vId,$userId,$select='',$sum=false,$query='get'){
    $NonConfigurableItems = NonConfigurableItemStore::join('non_configurable_items','non_configurable_item_store.nonConfigurableId','non_configurable_items.id')->join('quotation','non_configurable_item_store.quotationId','quotation.id')->leftJoin("quotation_versions",function($join) use ($vId): void{
        $join->on("quotation.id","quotation_versions.quotation_id")
            ->On("quotation_versions.id","=","quotation.VersionId")
            ->where("quotation_versions.id","=",$vId);
    });
    $NonConfigurableItems = $NonConfigurableItems->where(['non_configurable_item_store.quotationId'=>$Id, 'quotation.id'=>$Id,'non_configurable_item_store.versionId'=>$vId])->wherein('non_configurable_item_store.userId',$userId);

    if(!empty($select)){
        $NonConfigurableItems = $NonConfigurableItems->select('non_configurable_item_store.*');
    }else{
        $NonConfigurableItems = $NonConfigurableItems->select('non_configurable_items.*','non_configurable_item_store.id as NonConfigId','non_configurable_item_store.quantity','non_configurable_item_store.total_price','non_configurable_item_store.price as storePrice');
    }

    if($sum == true){
        $NonConfigurableItems = $NonConfigurableItems->orderBy('non_configurable_item_store.id','desc')->sum('non_configurable_item_store.total_price');
    }else{
        $NonConfigurableItems = $NonConfigurableItems->orderBy('non_configurable_item_store.id','desc')->$query();
    }


    return $NonConfigurableItems;
}

function ArchitraveTypeName($ArchitraveType){
    $ArchitraveType = trim($ArchitraveType);

    if($ArchitraveType == 'Chamford'){
        $ArchitraveType = 'Chamfered';
    }
    return $ArchitraveType;
}

function itemAdjustCount($Id,$vId): float|int{
    if (!isset($vId) || $vId <= 0) {
        $vId = 0;
    }

    $Schedule = Item::join('item_master','items.itemId','item_master.itemID')
        ->where(['items.VersionId'=>$vId,'items.QuotationId' => $Id])->get();

    $TotalDoorSetPrice = 0;

    if (!empty($Schedule)) {
        foreach ($Schedule as $row) {

            // 🔥 Final calculation
            $basePrice = floatval($row->DoorsetPrice ?? 0);
            $leafDelta = floatval($row->leaf_price_delta ?? 0);

            if ($leafDelta) {
                $finalPrice = $leafDelta;
            } elseif ($row->AdjustPrice) {
                $finalPrice = floatval($row->AdjustPrice);
            } else {
                $finalPrice = $basePrice;
            }

            $TotalDoorSetPrice += $finalPrice;
        }
    }

    return $TotalDoorSetPrice;
}

function countTotalPrice($Id,$vId,$itemId=0, $type=null): array{
    if($vId > 0){
        $QV = QuotationVersion::where('id',$vId)->first();
        $vId = $QV->version;
    }

    $bomVersion = BOMCalculation::where('QuotationId',$Id)->get()->first();
    if($vId == 0 || $bomVersion->VersionId == 0 || $bomVersion->VersionId == NULL){
        $data = BOMCalculation::join('items','items.itemId','bom_calculations.itemId')->join('item_master','item_master.itemID','items.itemId')->where('bom_calculations.QuotationId',$Id)->whereNotNull('bom_calculations.itemId')->select('bom_calculations.*')->get();

        $laborCost = BOMCalculation::join('items','items.itemId','bom_calculations.itemId')->join('item_master','item_master.itemID','items.itemId')->select('bom_calculations.*',DB::raw('count(*) as count'),DB::raw('sum(QuantityOfDoorTypes) as sum'),DB::raw('sum(UnitCost) as sum_UnitCost'),DB::raw('sum(TotalCost) as sum_TotalCost'),DB::raw('sum(UnitPriceSell) as sum_UnitPriceSell'),DB::raw('sum(GTSellPrice) as sum_GTSellPrice'))->where('bom_calculations.QuotationId',$Id)->where('bom_calculations.Category','GeneralLabourCosts')->whereNotNull('bom_calculations.itemId')->groupBy('bom_calculations.Description')->get();
    }elseif(!$itemId){
        $data = BOMCalculation::join('items','items.itemId','bom_calculations.itemId')->join('item_master','item_master.itemID','items.itemId')->where('bom_calculations.QuotationId',$Id)->where('bom_calculations.VersionId',$vId)->whereNotNull('bom_calculations.itemId')->select('bom_calculations.*')->get();

        $laborCost = BOMCalculation::join('items','items.itemId','bom_calculations.itemId')->join('item_master','item_master.itemID','items.itemId')->select('bom_calculations.*',DB::raw('count(*) as count'),DB::raw('sum(QuantityOfDoorTypes) as sum'),DB::raw('sum(UnitCost) as sum_UnitCost'),DB::raw('sum(TotalCost) as sum_TotalCost'),DB::raw('sum(UnitPriceSell) as sum_UnitPriceSell'),DB::raw('sum(GTSellPrice) as sum_GTSellPrice'))->where('bom_calculations.QuotationId',$Id)->where('bom_calculations.VersionId',$vId)->where('bom_calculations.Category','GeneralLabourCosts')->whereNotNull('bom_calculations.itemId')->groupBy('bom_calculations.Description')->get();
    }elseif(!is_int($itemId)){
        $doorType = $itemId;
        $data = BOMCalculation::join('items','items.itemId','bom_calculations.itemId')->leftJoin('item_master','item_master.itemID','items.itemId')->where('bom_calculations.QuotationId',$Id)->where('bom_calculations.DoorType', $doorType)->where('bom_calculations.VersionId',$vId)->whereNotNull('bom_calculations.itemId')->select('bom_calculations.*')->get();

        $laborCost = BOMCalculation::join('items','items.itemId','bom_calculations.itemId')->leftJoin('item_master','item_master.itemID','items.itemId')->select('bom_calculations.*',DB::raw('count(*) as count'),DB::raw('sum(QuantityOfDoorTypes) as sum'),DB::raw('sum(UnitCost) as sum_UnitCost'),DB::raw('sum(TotalCost) as sum_TotalCost'),DB::raw('sum(UnitPriceSell) as sum_UnitPriceSell'),DB::raw('sum(GTSellPrice) as sum_GTSellPrice'))->where('bom_calculations.QuotationId',$Id)->where('bom_calculations.VersionId',$vId)->where('bom_calculations.DoorType', $doorType)->where('bom_calculations.Category','GeneralLabourCosts')->whereNotNull('bom_calculations.itemId')->groupBy('bom_calculations.Description')->get();

    }else{
        $data = BOMCalculation::join('items','items.itemId','bom_calculations.itemId')->join('item_master','item_master.itemID','items.itemId')->where('bom_calculations.QuotationId',$Id)->where('bom_calculations.itemId', $itemId)->where('bom_calculations.VersionId',$vId)->whereNotNull('bom_calculations.itemId')->select('bom_calculations.*')->get();

        $laborCost = BOMCalculation::join('items','items.itemId','bom_calculations.itemId')->join('item_master','item_master.itemID','items.itemId')->select('bom_calculations.*',DB::raw('count(*) as count'),DB::raw('sum(QuantityOfDoorTypes) as sum'),DB::raw('sum(UnitCost) as sum_UnitCost'),DB::raw('sum(TotalCost) as sum_TotalCost'),DB::raw('sum(UnitPriceSell) as sum_UnitPriceSell'),DB::raw('sum(GTSellPrice) as sum_GTSellPrice'))->where('bom_calculations.QuotationId',$Id)->where('bom_calculations.VersionId',$vId)->where('bom_calculations.itemId', $itemId)->where('bom_calculations.Category','GeneralLabourCosts')->whereNotNull('bom_calculations.itemId')->groupBy('bom_calculations.Description')->get();
    }

    $IntumescentSealData = collect($data)->where("Category", "IntumescentSeal")->groupBy('Description');

    $total=0; $GTSellPrice=0; $Margin = 0;

    foreach($data as $value){
        $arr = ['GlazingBeads', 'Frame', 'Accoustics', 'Architrave', 'Glass', 'GlazingSystem', 'LeafSetBesPoke', 'MachiningCosts'];
        if(in_array($value->Category, $arr)){
            $total += $value->TotalCost;
            $GTSellPrice += $value->GTSellPrice;
            $Margin += $value->Margin;
        }
    }

    foreach($laborCost as $value){
        if($value->Category == 'GeneralLabourCosts'){
            $total += $value->sum_TotalCost;
            $GTSellPrice += $value->sum_GTSellPrice;
            $Margin += $value->Margin;
        }
    }


    $intumescentTotal = 0;
    $intumescentGTSell = 0;
    $intumescentMargin = 0;

    foreach($IntumescentSealData as $IntumescentSealDataGroup){
        foreach($IntumescentSealDataGroup as $IntumescentSealDataGroupRow){
            $intumescentTotal +=  $IntumescentSealDataGroupRow->TotalCost;
            $intumescentGTSell +=  $IntumescentSealDataGroupRow->GTSellPrice;
            $intumescentMargin +=  $IntumescentSealDataGroupRow->Margin;
        }
    }


    $total += $intumescentTotal;
    $GTSellPrice += $intumescentGTSell;
    $Margin += $intumescentMargin;

    $res = [];
    $res['totalCost'] = $total;
    $res['GTSellPrice'] = $GTSellPrice;
    $res['margin'] = $Margin;
    return $res;
}


function filterTimberSpecies($type,$configurationDoor="",$fireRating="",$swingType="",$foursided=""){
    $UserId = CompanyUsers();
    $authdata = Auth::user();
    $lippingSpecies=[];
    // $qmarkFireRating = $rawFireRating !== null && $rawFireRating !== '' ? $rawFireRating : $fireRating;

    $SelectedLippingSpecies = SelectedLippingSpeciesItems::wherein('selected_lipping_species_items.selected_user_id', $UserId)->groupBy("selected_lipping_species_id")->get();
    $SelectedLippingSpeciesIds = array_column($SelectedLippingSpecies->toArray(), "selected_lipping_species_id");

    if($type == "Frame"){
        if($configurationDoor == 2 || $configurationDoor == 3 || $configurationDoor == 4 || $configurationDoor == 5 || $configurationDoor == 6 || $configurationDoor == 9){
            if (isHalspanFd30QMarkEnabled($configurationDoor, $fireRating)) {
                $lippingSpecies = GetOptions([
                    ["lipping_species.Status", "=", 1],
                    ["lipping_species.MinValue", ">=", 450]
                ], "join", "lippingSpecies", "query", [], [
                    ["lipping_species.MaxValues", ">=", 450]
                ]);
            }else if (isHalspanFd60QMarkEnabled($configurationDoor, $fireRating)) {
                $lippingSpecies = GetOptions([
                    ["lipping_species.Status", "=", 1],
                    ["lipping_species.MinValue", ">=", 530]
                ], "join", "lippingSpecies", "query", [], [
                    ["lipping_species.MaxValues", ">=", 530]
                ]);
            } elseif ($fireRating=="FD30" || $fireRating=="FD30s") {
                $lippingSpecies = GetOptions([
                    ["lipping_species.Status", "=", 1],
                    ["lipping_species.MinValue", ">=", 510]
                ], "join", "lippingSpecies", "query", [], [
                    ["lipping_species.MaxValues", ">=", 510]
                ]);

            } elseif ($fireRating=="FD60" || $fireRating=="FD60s") {
                $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 640]], "join", "lippingSpecies", "query",[],[["lipping_species.MaxValues", ">=", 640]]);
            }

        }elseif($configurationDoor == 7){
            if (isFlamebreakFd30QMarkEnabled($configurationDoor, $fireRating)) {
                $lippingSpecies = GetOptions([
                    ["lipping_species.Status", "=", 1],
                    ["lipping_species.MinValue", ">=", 500]
                ], "join", "lippingSpecies", "query", [], [
                    ["lipping_species.MaxValues", ">=", 500]
                ]);
            } else if (isFlamebreakFd60QMarkEnabled($configurationDoor, $fireRating)) {
                $lippingSpecies = GetOptions([
                    ["lipping_species.Status", "=", 1],
                    ["lipping_species.MinValue", ">=", 640]
                ], "join", "lippingSpecies", "query", [], [
                    ["lipping_species.MaxValues", ">=", 640]
                ]);
            } else if ($foursided == 1) {
                if ($fireRating=="FD30" || $fireRating=="FD30s") {
                    $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", 640]], "join", "lippingSpecies", "query",[],[["lipping_species.MaxValues", ">=", 640]]);
                } elseif ($fireRating=="FD60" || $fireRating=="FD60s") {
                    $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue",  640]], "join", "lippingSpecies", "query",[],[["lipping_species.MaxValues", ">=", 640]]);
                }
            } elseif ($fireRating=="FD30" || $fireRating=="FD30s") {
                $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 510]], "join", "lippingSpecies", "query",[],[["lipping_species.MaxValues", ">=", 510]]);
            } elseif ($fireRating=="FD60" || $fireRating=="FD60s") {
                $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 640]], "join", "lippingSpecies", "query",[],[["lipping_species.MaxValues", ">=", 640]]);
            }

        }
        elseif($configurationDoor == 1 || $configurationDoor == 8){
            if (isStreboardFd30QMarkEnabled($configurationDoor, $fireRating) || isStreboardFd60QMarkEnabled($configurationDoor, $fireRating)) {
                $lippingSpecies = GetOptions([
                    ["lipping_species.Status", "=", 1],
                    ["lipping_species.MinValue", ">=", 450]
                ], "join", "lippingSpecies", "query", [], [
                    ["lipping_species.MaxValues", ">=", 450]
                ]);
            }else if ($fireRating=="FD30" || $fireRating=="FD30s") {
                $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 450]], "join", "lippingSpecies", "get",[],[["lipping_species.MaxValues", ">=", 450]]);
            } elseif ($fireRating=="FD60" || $fireRating=="FD60s") {
                $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 640]], "join", "lippingSpecies", "query",[],[["lipping_species.MaxValues", ">=", 640]]);
            }
        }
    }

    if($type == "Other" && ($fireRating == "FD30" || $fireRating == "FD30s" || $fireRating == "FD60" || $fireRating == "FD60s")){
        if (isHalspanFd30QMarkEnabled($configurationDoor, $fireRating) || isHalspanFd60QMarkEnabled($configurationDoor, $fireRating) || isStreboardFd30QMarkEnabled($configurationDoor, $fireRating) || isStreboardFd60QMarkEnabled($configurationDoor, $fireRating) || isFlamebreakFd30QMarkEnabled($configurationDoor, $fireRating) || isFlamebreakFd60QMarkEnabled($configurationDoor, $fireRating)) {
            $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 650]], "join", "lippingSpecies", "query",[],[["lipping_species.MinValue", "<=", 650], ["lipping_species.MaxValues", ">=", 650]]);
        } else {
            $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 640]], "join", "lippingSpecies", "query",[],[["lipping_species.MinValue", "<=", 640], ["lipping_species.MaxValues", ">=", 640]]);
        }
    }

    if($fireRating=="NFR" || $type == "Architrave"){
        $lippingSpecies = GetOptions([["lipping_species.Status", "=", 1]], "join", "lippingSpecies", "query");
    }

    if ($lippingSpecies instanceof \Illuminate\Database\Eloquent\Builder) {
        // If it's a query builder, finalize it now
        $lippingSpecies = $lippingSpecies->get();
    } elseif (is_array($lippingSpecies)) {
        // If it's an array, convert it to a collection
        $lippingSpecies = collect($lippingSpecies);
    }

    $isStreboardFd30QMarkEnabled = isStreboardFd30QMarkEnabled($configurationDoor, $fireRating);
    $isStreboardFd60QMarkEnabled = isStreboardFd60QMarkEnabled($configurationDoor, $fireRating);
    $isFd30QMarkEnabled = isHalspanFd30QMarkEnabled($configurationDoor, $fireRating);
    $isFd60QMarkEnabled = isHalspanFd60QMarkEnabled($configurationDoor, $fireRating);
    $isFlamebreakFd60QMarkEnabled = isFlamebreakFd60QMarkEnabled($configurationDoor, $fireRating);

    if ($type == "Frame" && ($isFd30QMarkEnabled || $isFd60QMarkEnabled || $isStreboardFd30QMarkEnabled || $isStreboardFd60QMarkEnabled || $isFlamebreakFd60QMarkEnabled)) {

        $excludeSpecies = ['Ash', 'Iroko'];

        if ($isFd60QMarkEnabled || $isStreboardFd60QMarkEnabled) {
            $excludeSpecies[] = 'Beech';
        }

        $lippingSpecies = $lippingSpecies
            ->filter(function ($item) use ($excludeSpecies) {
                foreach ($excludeSpecies as $species) {
                    if (stripos($item->SpeciesName, $species) !== false) {
                        return false;
                    }
                }

                return true;
            })
            ->values();
    }

    // 🚫 Remove MDF when Double Acting (DA)
    if ($swingType == "DA") {
        $lippingSpecies = $lippingSpecies->filter(function ($item) {
            return stripos($item->SpeciesName, 'MDF') === false;
        })->values();
    }

    if(in_array($authdata->UserType, [1,4])){
        $lippingSpecies = $lippingSpecies->values(); // Return as collection
    } else {
        $lippingSpecies = $lippingSpecies->whereIn("id",  $SelectedLippingSpeciesIds)->values(); // Filtered
    }

    return $lippingSpecies;
}

function filterOnlyLippingSpecies($type,$configurationDoor="",$fireRating="",$foursided=""){
    $UserId = CompanyUsers();
    $authdata = Auth::user();
    $OnlylippingSpecies=[];

    $SelectedLippingSpecies = SelectedLippingSpeciesItems::wherein('selected_lipping_species_items.selected_user_id', $UserId)->groupBy("selected_lipping_species_id")->get();
    $SelectedLippingSpeciesIds = array_column($SelectedLippingSpecies->toArray(), "selected_lipping_species_id");

    if($type == "Lipping" && ($fireRating == "FD30" || $fireRating == "FD30s" || $fireRating == "FD60" || $fireRating == "FD60s" || $fireRating == "NFR")){
        // $OnlylippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 640]], "join", "Lipping", "query",[],[]);
        $OnlylippingSpecies = GetOptions([["lipping_species.Status", "=", 1], ["lipping_species.MinValue", ">=", 640]], "join", "lippingSpecies", "query",[],[["lipping_species.MaxValues", ">=", 640]]);
    }
    if ($OnlylippingSpecies instanceof \Illuminate\Database\Eloquent\Builder) {
        $OnlylippingSpecies = $OnlylippingSpecies->get();
    } elseif (is_array($OnlylippingSpecies)) {
        $OnlylippingSpecies = collect($OnlylippingSpecies);
    }

    if (in_array($authdata->UserType, [1, 4])) {
        // already a collection, do nothing
    } else {
        $OnlylippingSpecies = $OnlylippingSpecies->whereIn("id", $SelectedLippingSpeciesIds);
    }

    return array_values($OnlylippingSpecies->toArray());
}

function GetlippingSpeciesName($LippingSpeciesNames){
    if (!empty($LippingSpeciesNames)) {
        $LippingSpeciesName = LippingSpecies::where('SpeciesName','LIKE',$LippingSpeciesNames)->first();
        if ($LippingSpeciesName != null) {
            return $LippingSpeciesName->id ?? '';
        }
    }

    return null;
}

///halspan bom calculation
function HalspanBomCalculation($request,$userLoginId=null): void{
    $userIds = CompanyUsers(false,$userLoginId);
    if ($request->fireRating == 'FD30' || $request->fireRating == 'FD30s') {
        $fireRatingVal = 'FD30';
    } elseif ($request->fireRating == 'FD60' || $request->fireRating == 'FD60s') {
        $fireRatingVal = 'FD60';
    } else{
        $fireRatingVal = 'NFR';
    }

    $configurationDoor = configurationDoor($request->issingleconfiguration);
    $fireRatingDoor = fireRatingDoor($fireRatingVal);

    $version_id = QuotationVersion::where('quotation_id', $request->QuotationId)->where('id', $request->version_id)->value('version');
    //glazing beads
    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->where('VersionId',$version_id)->first();
    }

    $SelectedOption = SelectedOption::wherein('SelectedUserId', $userIds)->where('configurableitems',$request->issingleconfiguration)->get();

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId)){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('VersionId',$version_id)->where('itemId',$request->itemID)->delete();
    }

    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->first();
    }

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId) && $BOMCalculation->VersionId == 0){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->delete();
    }

    glazingBeadExport($request,$userIds,$userLoginId);

    //frame
    frameExport($request,$userIds,$userLoginId);

    //glass
    GlassExport($request,$userIds,$configurationDoor);

    //glazing system
    glazingExport($request,$userIds,$configurationDoor);

    //Intumescent Seal
    IntumescentExport($request,$userIds,$userLoginId);

    //Ironmongery Material Costs
    IronmongeryCostExport($request,$version_id,$userIds,$userLoginId);

    //Ironmongery & Machining Costs
    MachiningCostExport($request,$userIds,$userLoginId);

    //LeafSetBesPoke
    LeafSetBesPoke($request,$userIds,$configurationDoor);

    //Accoustics
    AccousticsExport($request,$userIds);

    // General Labour Costs
    commonGeneralLabourCost($request,$userIds);
}

function glazingBeadExport($request,$userIds,$userLoginId): void{
    $allSettings = DoorFrameConstruction::where('UserId', $userLoginId ?? Auth()->user()->id)->get()->keyBy('DoorFrameConstruction');

    $VisionPanelWidthNFR = 0;
    $VisionPanelHeightNFR = 0;
    $VisionPanelWidthFD60 = 0;
    $VisionPanelHeightFD60 = 0;

    if(!empty($request->glazingBeadSpecies) && !empty($request->glazingBeads) && !empty($request->glazingBeadsThickness) &&  !empty($request->glazingBeadsHeight) &&  (!empty($request->vP1Width) && !empty($request->vP1Height1) && !empty($request->visionPanelQuantity)) ||  (!empty($request->vP2Width) && !empty($request->vP2Height1) && !empty($request->visionPanelQuantityforLeaf2))){
        $selected_lipping_species = LippingSpecies::where('id', $request->glazingBeadSpecies)->get();

        if(!empty($allSettings['VPBead.NRF'])){
            $VisionPanelWidthNFR = $allSettings['VPBead.NRF']->Width;
            $VisionPanelHeightNFR = $allSettings['VPBead.NRF']->Height;
        }
        if(!empty($allSettings['VPBead.FD60'])){
            $VisionPanelWidthFD60 = $allSettings['VPBead.FD60']->Width;
            $VisionPanelHeightFD60 = $allSettings['VPBead.FD60']->Height;
        }

        // CHANGED BY @UT 22-02-2024
        if(!empty($request->glazingBeadsThickness)){
            // $glazingBeadsThickness = round($request->glazingBeadsThickness/25.4,1);
            $glazingBeadsThickness = getLippingSpeciesNearTheeknessValue($request->glazingBeadsThickness);

            // CHANGED BY @UT 22-02-2024
            $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->glazingBeadSpecies)->where('selected_thickness','>=',$glazingBeadsThickness)->get()->first();

            if($unitcost){
                $pricePerLM = ($request->glazingBeadsThickness*$request->glazingBeadsHeight*$unitcost->selected_price)/1000000;
                if($request->visionPanelQuantity == '1'){
                    $LMOfGlazing = ($request->vP1Width*2)+($request->vP1Height1*2);
                }elseif($request->visionPanelQuantity == '2'){
                    $LMOfGlazing = ($request->vP1Width*2)+($request->vP1Height1*2)+($request->vP1Width*2)+($request->vP1Height2*2);
                }elseif($request->visionPanelQuantity == '3'){
                    $LMOfGlazing = ($request->vP1Width*2)+($request->vP1Height1*2)+($request->vP1Width*2)+($request->vP1Height2*2)+($request->vP1Width*2)+($request->vP1Height3*2);
                }elseif($request->visionPanelQuantity == '4'){

                    $LMOfGlazing = ($request->vP1Width*2)+($request->vP1Height1*2)+($request->vP1Width*2)+($request->vP1Height2*2)+($request->vP1Width*2)+($request->vP1Height3*2)+($request->vP1Width*2)+($request->vP1Height4*2);
                }elseif($request->visionPanelQuantity == '5'){
                    $LMOfGlazing = ($request->vP1Width*2)+($request->vP1Height1*2)+($request->vP1Width*2)+($request->vP1Height2*2)+($request->vP1Width*2)+($request->vP1Height3*2)+($request->vP1Width*2)+($request->vP1Height4*2)+($request->vP1Width*2)+($request->vP1Height5*2);
                }

                if($request->doorsetType == 'DD' || $request->doorsetType == 'leaf_and_a_half'){
                    if($request->visionPanelQuantityforLeaf2 == '1'){
                        $LMOfGlazing += ($request->vP2Width*2)+($request->vP2Height1*2);
                    }elseif($request->visionPanelQuantityforLeaf2 == '2'){
                        $LMOfGlazing += ($request->vP2Width*2)+($request->vP2Height1*2)+($request->vP2Width*2)+($request->vP2Height2*2);
                    }elseif($request->visionPanelQuantityforLeaf2 == '3'){
                        $LMOfGlazing += ($request->vP2Width*2)+($request->vP2Height1*2)+($request->vP2Width*2)+($request->vP2Height2*2)+($request->vP2Width*2)+($request->vP2Height3*2);
                    }elseif($request->visionPanelQuantityforLeaf2 == '4'){
                        $LMOfGlazing += ($request->vP2Width*2)+($request->vP2Height1*2)+($request->vP2Width*2)+($request->vP2Height2*2)+($request->vP2Width*2)+($request->vP2Height3*2)+($request->vP2Width*2)+($request->vP2Height4*2);
                    }elseif($request->visionPanelQuantityforLeaf2 == '5'){
                        $LMOfGlazing += ($request->vP2Width*2)+($request->vP2Height1*2)+($request->vP2Width*2)+($request->vP2Height2*2)+($request->vP2Width*2)+($request->vP2Height3*2)+($request->vP2Width*2)+($request->vP2Height4*2)+($request->vP2Width*2)+($request->vP2Height5*2);
                    }
                }

                $LMOfGlazingSystem = $LMOfGlazing/1000;
                $unit_cost = $pricePerLM*$LMOfGlazingSystem;
            }else{
                $unit_cost = 0;
            }
        }else{
            $unit_cost = 0;
        }

        $margin = BOMSetting::wherein('UserId',$userIds)->value('margin_for_material');
        $word = str_replace('_', ' ',  $request->glazingBeads);
        $words = explode(" ", $word);
        $acronym = "";

        foreach ($words as $w) {
        $acronym .= $w[0];
        }

        $GlazingBeadFinish = $request->glazingBeadFinish ?? 'Lacquer';

        if($request->visionPanelQuantity == '1'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP1Width.'mm x '.$request->vP1Height1.'mm';
        }elseif($request->visionPanelQuantity == '2'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP1Width.'mm x '.$request->vP1Height1.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height2.'mm';
        }elseif($request->visionPanelQuantity == '3'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .' |'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP1Width.'mm x '.$request->vP1Height1.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height2.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height3.'mm';
           // dd($description);
        }elseif($request->visionPanelQuantity == '4'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP1Width.'mm x '.$request->vP1Height1.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height2.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height3.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height4.'mm';
        }elseif($request->visionPanelQuantity == '5'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP1Width.'mm x '.$request->vP1Height1.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height2.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height3.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height4.'mm, & '.$request->vP1Width.'mm x '.$request->vP1Height5.'mm';
        }

        if($request->doorsetType == 'DD' || $request->doorsetType == 'leaf_and_a_half'){
            if($request->visionPanelQuantityforLeaf2 == '1'){
                $description .= 'and '.$request->vP2Width.'mm x '.$request->vP2Height1.'mm';
            }elseif($request->visionPanelQuantityforLeaf2 == '2'){
                $description .= 'and '.$request->vP2Width.'mm x '.$request->vP2Height1.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height2.'mm';
            }elseif($request->visionPanelQuantityforLeaf2 == '3'){
                $description .= 'and '.$request->vP2Width.'mm x '.$request->vP2Height1.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height2.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height3.'mm';
            // dd($description);
            }elseif($request->visionPanelQuantityforLeaf2 == '4'){
                $description .= 'and '.$request->vP2Width.'mm x '.$request->vP2Height1.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height2.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height3.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height4.'mm';
            }elseif($request->visionPanelQuantityforLeaf2 == '5'){
                $description .= 'and '.$request->vP2Width.'mm x '.$request->vP2Height1.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height2.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height3.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height4.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height5.'mm';
            }
        }

        $category = 'GlazingBeads';
        $frame_unit = 'Each';
        $QtyPerDoorType = $request->visionPanelQuantity * 2;
        if($request->doorsetType == 'DD' || $request->doorsetType == 'leaf_and_a_half'){
            $QtyPerDoorType += $request->visionPanelQuantityforLeaf2 * 2;
        }
        $total_cost = $unit_cost*$QtyPerDoorType;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost,$QtyPerDoorType,$total_cost);

    } else if(!empty($request->glazingBeadSpecies) && !empty($request->glazingBeads) && !empty($request->glazingBeadsThickness) &&  !empty($request->glazingBeadsHeight) &&  !empty($request->vP2Width) && !empty($request->vP2Height1) && !empty($request->visionPanelQuantityforLeaf2) && empty($request->vP1Width) && empty($request->vP1Height1)){
        $selected_lipping_species = LippingSpecies::where('id', $request->glazingBeadSpecies)->get();

        // CHANGED BY @UT 22-02-2024
        if(!empty($request->glazingBeadsThickness)){
            // $glazingBeadsThickness = round($request->glazingBeadsThickness/25.4,1);
            $glazingBeadsThickness = getLippingSpeciesNearTheeknessValue($request->glazingBeadsThickness);

            // CHANGED BY @UT 22-02-2024
            $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->glazingBeadSpecies)->where('selected_thickness','>=',$glazingBeadsThickness)->get()->first();

            if($unitcost){
                $pricePerLM = ($request->glazingBeadsThickness*$request->glazingBeadsHeight*$unitcost->selected_price)/1000000;
                if($request->visionPanelQuantityforLeaf2 == '1'){
                    $LMOfGlazing = ($request->vP2Width*2)+($request->vP2Height1*2);
                }elseif($request->visionPanelQuantityforLeaf2 == '2'){
                    $LMOfGlazing = ($request->vP2Width*2)+($request->vP2Height1*2)+($request->vP2Width*2)+($request->vP2Height2*2);
                }elseif($request->visionPanelQuantityforLeaf2 == '3'){
                    $LMOfGlazing = ($request->vP2Width*2)+($request->vP2Height1*2)+($request->vP2Width*2)+($request->vP2Height2*2)+($request->vP2Width*2)+($request->vP2Height3*2);
                }elseif($request->visionPanelQuantityforLeaf2 == '4'){
                    $LMOfGlazing = ($request->vP2Width*2)+($request->vP2Height1*2)+($request->vP2Width*2)+($request->vP2Height2*2)+($request->vP2Width*2)+($request->vP2Height3*2)+($request->vP2Width*2)+($request->vP2Height4*2);
                }elseif($request->visionPanelQuantityforLeaf2 == '5'){
                    $LMOfGlazing = ($request->vP2Width*2)+($request->vP2Height1*2)+($request->vP2Width*2)+($request->vP2Height2*2)+($request->vP2Width*2)+($request->vP2Height3*2)+($request->vP2Width*2)+($request->vP2Height4*2)+($request->vP2Width*2)+($request->vP1Height5*2);
                }

                $LMOfGlazingSystem = $LMOfGlazing/1000;
                $unit_cost = $pricePerLM*$LMOfGlazingSystem;
            }else{
                $unit_cost = 0;
            }
        }else{
            $unit_cost = 0;
        }

        $margin = BOMSetting::wherein('UserId',$userIds)->value('margin_for_material');
        $word = str_replace('_', ' ',  $request->glazingBeads);
        $words = explode(" ", $word);
        $acronym = "";

        foreach ($words as $w) {
        $acronym .= $w[0];
        }

        $GlazingBeadFinish = $request->glazingBeadFinish ?? 'Lacquer';

        if($request->visionPanelQuantityforLeaf2 == '1'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP2Width.'mm x '.$request->vP2Height1.'mm';
        }elseif($request->visionPanelQuantityforLeaf2 == '2'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP2Width.'mm x '.$request->vP2Height1.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height2.'mm';
        }elseif($request->visionPanelQuantityforLeaf2 == '3'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP2Width.'mm x '.$request->vP2Height1.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height2.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height3.'mm';
           // dd($description);
        }elseif($request->visionPanelQuantityforLeaf2 == '4'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP2Width.'mm x '.$request->vP2Height1.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height2.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height3.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height4.'mm';
        }elseif($request->visionPanelQuantityforLeaf2 == '5'){
            $description = $word.'|'.$selected_lipping_species[0]['SpeciesName'].'|'. $GlazingBeadFinish .'|'.$acronym.'_'.$request->glazingBeadsThickness.'mm x '.$request->glazingBeadsHeight.'mm|'.$request->vP2Width.'mm x '.$request->vP2Height1.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height2.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height3.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height4.'mm, & '.$request->vP2Width.'mm x '.$request->vP2Height5.'mm';
        }

        $category = 'GlazingBeads';
        $frame_unit = 'Each';
        $QtyPerDoorType = $request->visionPanelQuantityforLeaf2 * 2;
        $total_cost = $unit_cost*$QtyPerDoorType;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost,$QtyPerDoorType,$total_cost);

    }


    $VisionPanelWidthNFR = 0;
    $VisionPanelHeightNFR = 0;
    $VisionPanelWidthFD60 = 0;
    $VisionPanelHeightFD60 = 0;

    if ($request->overpanel == 'Fan_Light' && ( !empty($request->opglazingBeadsThickness) && !empty($request->opGlazingBeadSpecies))) {
        $selected_lipping_species = LippingSpecies::where('id', $request->opGlazingBeadSpecies)->get()->first();
        // $selected_lipping_species = SelectedLippingSpecies::where('LippingSpeciesId', $request->lippingSpecies)->get()->first();
        $word = str_replace('_', ' ',  $request->opGlazingBeads);
        $words = explode(" ", $word);
        $acronym = "";

        foreach ($words as $w) {
        $acronym .= $w[0];
        }

        if(!empty($allSettings['FanlightBead.NRF'])){
            $VisionPanelWidthNFR = $allSettings['FanlightBead.NRF']->Width;
            $VisionPanelHeightNFR = $allSettings['FanlightBead.NRF']->Height;
        }
        if(!empty($allSettings['FanlightBead.FD60'])){
            $VisionPanelWidthFD60 = $allSettings['FanlightBead.FD60']->Width;
            $VisionPanelHeightFD60 = $allSettings['FanlightBead.FD60']->Height;
        }

        $oPWidth = ($request->fireRating == 'NFR' || $request->fireRating == 'FD30s' || $request->fireRating == 'FD30') ? ($request->oPWidth - ($request->OpBeadThickness * 2) + $VisionPanelWidthNFR) : ($request->oPWidth - ($request->OpBeadThickness * 2) + $VisionPanelWidthFD60);

        $oPHeigth = ($request->fireRating == 'FD60s' || $request->fireRating == 'FD60') ? $request->oPHeigth - ($request->OpBeadThickness * 2) + $VisionPanelHeightFD60 : $request->oPHeigth - ($request->OpBeadThickness * 2) + $VisionPanelHeightNFR;

        $description = '[Fanlight Bead] '.str_replace('_', ' ',  $request->opGlazingBeads).'|'.$selected_lipping_species->SpeciesName.'|Primer|'.$acronym.'_'.$request->opglazingBeadsHeight.' x '.$request->opglazingBeadsThickness.'|'.$oPWidth.'mm x '.$oPHeigth.'mm';
        $category = 'GlazingBeads';
        $frame_unit = 'Each';
        $opglazingBeadsThickness = getLippingSpeciesNearTheeknessValue($request->opglazingBeadsThickness);
        if(in_array(Auth::user()->UserType, [1,4])){

            $unitcost = LippingSpeciesItems::where('lipping_species_id',$request->opGlazingBeadSpecies)->where('thickness','>=',$opglazingBeadsThickness)->get()->first();
        }else{
            $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->opGlazingBeadSpecies)->where('selected_thickness','>=',$opglazingBeadsThickness)->get()->first();

        }

        if(isset($unitcost->id)){

            $unitcost_selected_price = $unitcost->selected_price ?: $unitcost->price;
            $pricePerLM = ($request->opglazingBeadsThickness * $request->opglazingBeadsHeight * $unitcost_selected_price)/1000000;
            $LMOfGlazing = $request->oPWidth + $request->oPWidth + $request->oPHeigth + $request->oPHeigth;
            $LMOfGlazingSystem = $LMOfGlazing/1000;

            $unit_cost = $pricePerLM*$LMOfGlazingSystem;

            // if($request->doorsetType == 'DD'){
                $quantity_of_door_type = 2;
            // }elseif($request->doorsetType == 'SD'){
            //     $quantity_of_door_type = 1;
            // }else{
            //     $quantity_of_door_type = 1;
            // }

            $total_cost = $unit_cost*$quantity_of_door_type;

            SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost,$quantity_of_door_type,$total_cost);

        }
    }

    if ($request->sideLight1 == 'Yes' && (!empty($request->SlBeadThickness) && !empty($request->SideLight1GlazingBeadSpecies))) {
        $selected_lipping_species = LippingSpecies::where('id', $request->SideLight1GlazingBeadSpecies)->get()->first();
        $word = str_replace('_', ' ',  $request->SideLight1BeadingType);
        $words = explode(" ", $word);
        $acronym = "";

        foreach ($words as $w) {
        $acronym .= $w[0];
        }
        if(!empty($allSettings['SideBead.NRF'])){
            $VisionPanelWidthNFR = $allSettings['SideBead.NRF']->Width;
            $VisionPanelHeightNFR = $allSettings['SideBead.NRF']->Height;
        }
        if(!empty($allSettings['SideBead.FD60'])){
            $VisionPanelWidthFD60 = $allSettings['SideBead.FD60']->Width;
            $VisionPanelHeightFD60 = $allSettings['SideBead.FD60']->Height;
        }

        $SL1Width = ($request->fireRating == 'NFR' || $request->fireRating == 'FD30s' || $request->fireRating == 'FD30') ? ($request->SL1Width - ($request->sideLight1FrameThickness * 2) + $VisionPanelWidthNFR) : ($request->SL1Width - ($request->sideLight1FrameThickness * 2) + $VisionPanelWidthFD60);

        $SL1Height = ($request->fireRating == 'FD60s' || $request->fireRating == 'FD60') ? $request->SL1Height - ($request->sideLight1FrameThickness * 2) + $VisionPanelHeightFD60 : $request->SL1Height - ($request->sideLight1FrameThickness * 2) + $VisionPanelHeightNFR;

        $description = '[Side Screen Bead] '.str_replace('_', ' ',  $request->SideLight1BeadingType).'|'.$selected_lipping_species->SpeciesName.'|Primer|'.$acronym.'_'.$request->SlBeadThickness.' x '.$request->SlBeadHeight.'|'.$SL1Width.'mm x '.$SL1Height.'mm';
        $category = 'GlazingBeads';
        $frame_unit = 'Each';
        $SlBeadThickness = getLippingSpeciesNearTheeknessValue($request->SlBeadThickness);
        $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->SideLight1GlazingBeadSpecies)->where('selected_thickness','>=',$SlBeadThickness)->first();
        if(!empty($unitcost)){
            $unitcost_selected_price = $unitcost->selected_price ?: $unitcost->price;
        }else{
            $unitcost_selected_price = 0;
        }

        $pricePerLM = ($request->SlBeadThickness * $request->SlBeadHeight * $unitcost_selected_price)/1000000;
        $LMOfGlazing = $request->SL1Width + $request->SL1Width + $request->SL1Height + $request->SL1Height;
        $LMOfGlazingSystem = $LMOfGlazing/1000;
        $unit_cost = $pricePerLM*$LMOfGlazingSystem;
        // if($request->sideLight2=='Yes'){
        //     $unit_cost *= 2;
        //     $quantity_of_door_type = 2;
        // }else{
        //     $quantity_of_door_type = 1;
        // }
        $quantity_of_door_type = 2;

        $total_cost = $unit_cost*$quantity_of_door_type;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost,$quantity_of_door_type,$total_cost);
    }

    if ($request->sideLight2 == 'Yes' && (!empty($request->SlBeadThickness) && !empty($request->SideLight2GlazingBeadSpecies))) {
        $selected_lipping_species = LippingSpecies::where('id', $request->SideLight2GlazingBeadSpecies)->get()->first();

        $SideLight2GlazingBeadSpecies = ($request->copyOfSideLite1 == "Yes")?$request->SideLight1BeadingType:$request->SideLight2BeadingType;

        $sideLight2FrameThickness = ($request->copyOfSideLite1 == "Yes")?$request->sideLight1FrameThickness:$request->sideLight2FrameThickness;

        $word = str_replace('_', ' ',  $SideLight2GlazingBeadSpecies);
        $words = explode(" ", $word);
        $acronym = "";

        foreach ($words as $w) {
        $acronym .= $w[0];
        }

        if(!empty($allSettings['SideBead.NRF'])){
            $VisionPanelWidthNFR = $allSettings['SideBead.NRF']->Width;
            $VisionPanelHeightNFR = $allSettings['SideBead.NRF']->Height;
        }
        if(!empty($allSettings['SideBead.FD60'])){
            $VisionPanelWidthFD60 = $allSettings['SideBead.FD60']->Width;
            $VisionPanelHeightFD60 = $allSettings['SideBead.FD60']->Height;
        }

        $SL2Width = ($request->fireRating == 'NFR' || $request->fireRating == 'FD30s' || $request->fireRating == 'FD30') ? ($request->SL2Width - ($sideLight2FrameThickness * 2) + $VisionPanelWidthNFR) : ($request->SL2Width - ($sideLight2FrameThickness * 2) + $VisionPanelWidthFD60);

        $SL2Height = ($request->fireRating == 'FD60s' || $request->fireRating == 'FD60') ? $request->SL2Height - ($sideLight2FrameThickness * 2) + $VisionPanelHeightFD60 : $request->SL2Height - ($sideLight2FrameThickness * 2) + $VisionPanelHeightNFR;

        $description = '[Side Screen Bead2] '.str_replace('_', ' ',  $SideLight2GlazingBeadSpecies).'|'.$selected_lipping_species->SpeciesName.'|Primer|'.$acronym.'_'.$request->SlBeadThickness.' x '.$request->SlBeadHeight.'|'.$SL2Width.'mm x '.$SL2Height.'mm';
        $category = 'GlazingBeads';
        $frame_unit = 'Each';
        $SlBeadThickness = getLippingSpeciesNearTheeknessValue($request->SlBeadThickness);
        $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->SideLight2GlazingBeadSpecies)->where('selected_thickness','>=',$SlBeadThickness)->get()->first();
        $unitcost_selected_price = $unitcost?->selected_price ?? $unitcost?->price ?? 0;
        $pricePerLM = ($request->SlBeadThickness * $request->SlBeadHeight * $unitcost_selected_price)/1000000;
        $LMOfGlazing = $request->SL2Width + $request->SL2Width + $request->SL2Height + $request->SL2Height;
        $LMOfGlazingSystem = $LMOfGlazing/1000;
        $unit_cost = $pricePerLM*$LMOfGlazingSystem;
        // if($request->sideLight1=='Yes'){
        //     $unit_cost *= 2;
        //     $quantity_of_door_type = 2;
        // }else{
        //     $quantity_of_door_type = 1;
        // }
        $quantity_of_door_type = 2;

        $total_cost = $unit_cost*$quantity_of_door_type;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost,$quantity_of_door_type,$total_cost);
    }
}
///flamebreak bom calculation
function FlamebreakBomCalculation($request,$userLoginId=null): void{
    $userIds = CompanyUsers(false,$userLoginId);
    if ($request->fireRating == 'FD30' || $request->fireRating == 'FD30s') {
        $fireRatingVal = 'FD30';
    } elseif ($request->fireRating == 'FD60' || $request->fireRating == 'FD60s') {
        $fireRatingVal = 'FD60';
    } else{
        $fireRatingVal = 'NFR';
    }

    $configurationDoor = configurationDoor($request->issingleconfiguration);
    $fireRatingDoor = fireRatingDoor($fireRatingVal);

    $version_id = QuotationVersion::where('quotation_id', $request->QuotationId)->where('id', $request->version_id)->value('version');
    //glazing beads
    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->where('VersionId',$version_id)->first();
    }

    $SelectedOption = SelectedOption::wherein('SelectedUserId', $userIds)->where('configurableitems',$request->issingleconfiguration)->get();

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId)){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('VersionId',$version_id)->where('itemId',$request->itemID)->delete();
    }

    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->first();
    }

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId) && $BOMCalculation->VersionId == 0){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->delete();
    }

    glazingBeadExport($request,$userIds,$userLoginId);

    //frame
    frameExport($request,$userIds,$userLoginId);

    //glass
    GlassExport($request,$userIds,$configurationDoor);

    //glazing system
    glazingExport($request,$userIds,$configurationDoor);

    //Intumescent Seal
    IntumescentExport($request,$userIds,$userLoginId);

    //Ironmongery Material Costs
    IronmongeryCostExport($request,$version_id,$userIds,$userLoginId);

    //Ironmongery & Machining Costs
    MachiningCostExport($request,$userIds,$userLoginId);

    //LeafSetBesPoke
    LeafSetBesPoke($request,$userIds,$configurationDoor);

    //Accoustics
    AccousticsExport($request,$userIds);

    // General Labour Costs
    commonGeneralLabourCost($request,$userIds);
}

function BOMCAlculationExport($id,$version): array{
    $vid = ['selectVersionID'=>0,'selectVersion'=>0];
    if($vid > 0){
        $QV = QuotationVersion::where('id',$version)->first();
        $vid = $QV->version;
    }

    BOMCalculation::where('QuotationId',$id)->whereNull('bom_calculations.itemId')->delete();

    $quotation = Quotation::select('project.*','quotation.*','customers.CstCompanyName','project.ProjectName as projectname')->leftjoin('project','quotation.ProjectId','=','project.id')->leftjoin('customers','customers.UserId','quotation.MainContractorId')->where('quotation.id',$id)->first();
    $bomVersion = BOMCalculation::where('QuotationId',$id)->get()->first();
    if($vid == 0 || $bomVersion->VersionId == 0 || $bomVersion->VersionId == NULL){
        $data = BOMCalculation::join('item_master','item_master.itemID','bom_calculations.itemId')->join('items', 'items.itemId', '=', 'bom_calculations.itemId')->where('bom_calculations.QuotationId',$id)->whereNotNull('bom_calculations.itemId')->select('bom_calculations.*','items.configurableitems')->distinct('item_master.itemID')->get();

        $laborCost = BOMCalculation::join('item_master','item_master.itemID','bom_calculations.itemId')->select('bom_calculations.*',DB::raw('count(*) as count'),DB::raw('sum(QuantityOfDoorTypes) as sum'),DB::raw('sum(UnitCost) as sum_UnitCost'),DB::raw('sum(TotalCost) as sum_TotalCost'),DB::raw('sum(UnitPriceSell) as sum_UnitPriceSell'),DB::raw('sum(GTSellPrice) as sum_GTSellPrice'))->where('bom_calculations.QuotationId',$id)->where('bom_calculations.Category','GeneralLabourCosts')->whereNotNull('bom_calculations.itemId')->groupBy('bom_calculations.Description')->distinct('item_master.itemID')->get();
    }else{
        $data = BOMCalculation::join('item_master','item_master.itemID','bom_calculations.itemId')->join('items', 'items.itemId', '=', 'bom_calculations.itemId')->where('bom_calculations.QuotationId',$id)->where('bom_calculations.VersionId',$vid)->whereNotNull('bom_calculations.itemId')->select('bom_calculations.*','items.configurableitems')->distinct('item_master.itemID')->get();

        $laborCost = BOMCalculation::join('item_master','item_master.itemID','bom_calculations.itemId')->select('bom_calculations.*',DB::raw('count(*) as count'),DB::raw('sum(QuantityOfDoorTypes) as sum'),DB::raw('sum(UnitCost) as sum_UnitCost'),DB::raw('sum(TotalCost) as sum_TotalCost'),DB::raw('sum(UnitPriceSell) as sum_UnitPriceSell'),DB::raw('sum(GTSellPrice) as sum_GTSellPrice'))->where('bom_calculations.QuotationId',$id)->where('bom_calculations.VersionId',$vid)->where('bom_calculations.Category','GeneralLabourCosts')->whereNotNull('bom_calculations.itemId')->groupBy('bom_calculations.Description')->distinct('item_master.itemID')->get();
    }

    $currency = QuotationCurrency($quotation->Currency);
    $today = Carbon::now()->format('d-m-Y');
    $userName = Auth::user()->FirstName ." ".Auth::user()->LastName;
    $totDoorsetType = NumberOfDoorSets($version,$id);
    $totIronmongerySet = Item::join('item_master','item_master.itemID','items.itemId')->where(['items.QuotationId' => $id,'items.VersionId'=>$version])->whereNotNull('items.IronmongeryID')->count();
    $version = $bomVersion->VersionId;
    $item_details = Item::where(['QuotationId'=>$id])->get();

    $result = ['data'=>$data,'quotation'=>$quotation,'currency'=>$currency,'laborCost'=>$laborCost,'today'=>$today,'userName'=>$userName,'version'=>$version,'totDoorsetType'=>$totDoorsetType,'totIronmongerySet'=>$totIronmongerySet,'item_details'=>$item_details];
    return $result;
}

function BOMScreenCalculationExport($id,$version){
    $vid = ['selectVersionID'=>0,'selectVersion'=>0];
        if($vid > 0){
            $QV = QuotationVersion::where('id',$version)->first();
            $vid = $QV->version;
        }
        // $vid means version number(1,2,3,4 etc) and $version means version id or number
    $quotation = Quotation::select('project.*','quotation.*','customers.CstCompanyName','project.ProjectName as projectname')->leftjoin('project','quotation.ProjectId','=','project.id')->leftjoin('customers','customers.UserId','quotation.MainContractorId')->where('quotation.id',$id)->first();
    $bomVersion = ScreenBOMCalculation::where('QuotationId',$id)->get()->first();
    if ($vid == 0 || !isset($bomVersion->VersionId) || $bomVersion->VersionId == 0) {
        $data = ScreenBOMCalculation::join('side_screen_item_master','side_screen_item_master.ScreenID','screen_bom_calculations.ScreenID')->where('screen_bom_calculations.QuotationId',$id)->whereNotNull('screen_bom_calculations.ScreenID')->select('screen_bom_calculations.*')->distinct('side_screenitem_master.ScreenID')->get();
    }else{
        $data = ScreenBOMCalculation::join('side_screen_item_master','side_screen_item_master.ScreenID','screen_bom_calculations.ScreenID')->where('screen_bom_calculations.QuotationId',$id)->where('screen_bom_calculations.VersionId',$vid)->whereNotNull('screen_bom_calculations.ScreenID')->select('screen_bom_calculations.*')->distinct('side_screen_item_master.ScreenID')->get();
        }

    $currency = QuotationCurrency($quotation->Currency);
    $today = Carbon::now()->format('d-m-Y');
    $userName = Auth::user()->FirstName ." ".Auth::user()->LastName;
    $totDoorsetType = NumberOfScreenSets($version,$id);
    $version = $bomVersion->VersionId;
    $item_details = SideScreenItem::join('side_screen_item_master','side_screen_items.id','side_screen_item_master.ScreenID')->select('side_screen_items.*','side_screen_item_master.*')->where(['QuotationId'=>$id])->get();

    $GTSellPriceSum = 0;
    $TotalCostSum = 0;
    foreach($data as $value){
        $GTSellPriceSum += $value->GTSellPrice;
        $TotalCostSum += $value->TotalCost;
    }

    $result = ['data' => $data, 'quotation' => $quotation, 'currency' => $currency, 'today' => $today, 'userName' => $userName, 'version' => $version, 'totDoorsetType' => $totDoorsetType, 'item_details' => $item_details, 'GTSellPriceSum' => $GTSellPriceSum, 'TotalCostSum' => $TotalCostSum];

    return $result;
}

/**
 * @return \list<\non-empty-list>
 */
function getBomDoorTypeDetails($id, $version, $doorType, $category): array {
    $vid = QuotationVersion::where('id', $version)->value('version') ?? 0;

    BOMCalculation::where('QuotationId', $id)->whereNull('itemId')->delete();

    $data = BOMCalculation::join('item_master', 'item_master.itemID', 'bom_calculations.itemId')
        ->join('items', 'items.itemId', '=', 'bom_calculations.itemId')
        ->where([
            ['bom_calculations.QuotationId', $id],
            ['bom_calculations.VersionId', $vid],
            ['bom_calculations.DoorType', $doorType],
            ['bom_calculations.Category', $category]
        ])
        ->whereNotNull('bom_calculations.itemId')
        ->select('bom_calculations.*','items.configurableitems')
        ->distinct('item_master.itemID')
        ->get();

    $result = [];

    $mapping = [
        'Ironmongery&MachiningCosts' => [1, 2, 3, 4, 5, 'LMPerDoorType', 6],
        'GeneralLabourCosts' => [0, 1, 2, 3, 4, 5, 'LMPerDoorType', 'Unit', 'UnitCost', 'TotalCost', 'UnitPriceSell', 'GTSellPrice', 'Margin'],
        'MachiningCosts' => [0, 1, 2, 3, 4, 5, 'LMPerDoorType', 'Unit', 'UnitCost', 'TotalCost', 'UnitPriceSell', 'GTSellPrice', 'Margin'],
        // index 4 is intentionally repeated: the heading "Lipping Thickness/Lipping Species" is
        // ONE column for what LeafSetBesPoke() saves as two words (thickness, then species) — see
        // the words[3]/words[4] merge below — which shifts the leaf-size word into slot 4 for both
        // "Door Leaf Size" and "Door Dimensions Code" (this category has no separate dimensions
        // code of its own; every reference sheet from the client shows the leaf size in both).
        'LeafSetBesPoke' => [0, 1, 2, 3, 4, 4, 'LMPerDoorType', 'QuantityOfDoorTypes', 'Unit', 'UnitCost', 'TotalCost', 'UnitPriceSell', 'GTSellPrice', 'Margin'],
        'default' => [0, 1, 2, 3, 4, 5, 'LMPerDoorType', 'QuantityOfDoorTypes', 'Unit', 'UnitCost', 'TotalCost', 'UnitPriceSell', 'GTSellPrice', 'Margin']
    ];

    $fields = $mapping[$category] ?? $mapping['default'];

    foreach ($data as $index => $value) {
        $words = explode("|", (string) $value->Description);
        $row = [];

        // Door Details sheet: LeafSetBesPoke() saves lipping thickness and lipping species as two
        // separate words (e.g. "10mm" then "Oak"), but the sheet has ONE heading for both
        // ("Lipping Thickness/Lipping Species"). Merge them into word[3] ("10mm/Oak") and shift
        // the leaf-size word down into slot 4, matching the (index4,index4) mapping above.
        if ($category === 'LeafSetBesPoke' && isset($words[3], $words[4])) {
            $words[3] = trim($words[3]) . '/' . trim($words[4]);
            $words[4] = $words[5] ?? '';
        }

        // Frame sheet: the [Head] row should show the HEAD frame thickness and the [Bottom]
        // row the BOTTOM frame thickness in its Frame Size (depth x thickness x width).
        // Read those values live from the item; if not set, leave the stored base thickness.
        if ($category === 'Frame' && isset($words[0], $words[2])) {
            $loc = trim($words[0]);
            if ($loc === '[Head]' || $loc === '[Bottom]') {
                $frameItem = Item::where('itemId', $value->itemId)
                    ->where('QuotationId', $id)
                    ->where('VersionId', $vid)
                    ->first();
                if ($frameItem) {
                    $override = $loc === '[Head]'
                        ? ($frameItem->HeadFrameThickness ?? null)
                        : ($frameItem->BottomFrameThickness ?? null);
                    if (!empty($override)) {
                        $parts = explode(' x ', $words[2]);
                        if (count($parts) === 3) {
                            $parts[1] = $override . 'mm';
                            $words[2] = implode(' x ', $parts);
                        }
                    }
                }
            }
        }

        foreach ($fields as $field) {
            if ($field === 'DoorCore') {

                $doorCoreName = '';
                if (!empty($value->configurableitems)) {
                    $doorCoreName = doorcorename($value->configurableitems); // your function
                }

                $row[] = $doorCoreName;
            } elseif (is_int($field)) {
                // Cache $words[$field] to avoid repetitive access
                $wordValue = $words[$field] ?? '';
                if ($field === 2 && $category === 'Architrave') {
                    // For Architrave, the 3rd column (index 2) should show the frame thickness
                    $wordValue = ArchitraveTypeName($wordValue);
                }
                if (in_array($category, ['MachiningCosts', 'GeneralLabourCosts'])) {
                    $row[] = in_array($field, [2, 3, 4, 5]) ? round(floatval($wordValue), 2) : $wordValue;
                } else {
                    $row[] = $wordValue;
                }

                // $row[] = $words[$field] ?? '';
            } elseif ($field === 'TotalCost') {
                $row[] = round($value->$field, 2);
            } elseif ($field === 'Margin') {
                $row[] = number_format($value->$field) . '%';
            } else {
                $row[] = $value->$field ?? '';
            }
        }

        // dd($row);

        // Prepend the row index if not 'Ironmongery&MachiningCosts'
        if ($category !== 'Ironmongery&MachiningCosts') {
            array_unshift($row, $index + 1);
        }

        $result[] = $row;
    }

    return $result;
}

// Decoded "Breakdown" (Kraft Paper/Laminate/Veneer m2, lipping, core slab, finish) per Door Details
// row, in the same order as getBomDoorTypeDetails($id,$version,$doorType,'LeafSetBesPoke') so the
// export can insert one colour-coded block under each door row without touching that function's
// existing column layout.
function getLeafSetBespokeBreakdown($id, $version, $doorType): array {
    $vid = QuotationVersion::where('id', $version)->value('version') ?? 0;

    $data = BOMCalculation::join('item_master', 'item_master.itemID', 'bom_calculations.itemId')
        ->where([
            ['bom_calculations.QuotationId', $id],
            ['bom_calculations.VersionId', $vid],
            ['bom_calculations.DoorType', $doorType],
            ['bom_calculations.Category', 'LeafSetBesPoke']
        ])
        ->whereNotNull('bom_calculations.itemId')
        ->select('bom_calculations.*')
        ->distinct('item_master.itemID')
        ->get();

    $result = [];
    foreach ($data as $value) {
        $decoded = json_decode((string) $value->Breakdown, true);
        $result[] = $decoded['leaves'] ?? [];
    }

    return $result;
}

function ExportSideScreen($id,$version){
    $vid = ['selectVersionID'=>0,'selectVersion'=>0];
    if($vid > 0){
        $QV = QuotationVersion::where('id',$version)->first();
        $vid = $QV->version;
    }

    $result = SideScreenItem::join('side_screen_item_master', 'side_screen_items.id', 'side_screen_item_master.ScreenId')->where(['side_screen_items.QuotationId' => $id, 'side_screen_items.VersionId' => $version])->select('side_screen_items.*','side_screen_item_master.screenNumber','side_screen_item_master.plot_ref_no','side_screen_item_master.certification_no')->get();

    return $result;
}

function lippingName($id){
    $lipping_species = LippingSpecies::where('id', $id)->first();
    return $lipping_species->SpeciesName ?? '';
}

function ironmongeryGetCodeName($id): array{
    $data = explode(',',(string) $id);
    $name = [];
    $price = [];
    foreach($data as $val){
        $a = SelectedIronmongery::select('selected_ironmongery.id','ironmongery_info.Name','ironmongery_info.Code','ironmongery_info.Price')
            ->join('ironmongery_info', function ($join) {
                    $join->on('selected_ironmongery.ironmongery_id', '=', 'ironmongery_info.IronmongeryId');
                    $join->on('selected_ironmongery.UserId', '=', 'ironmongery_info.UserId');
                })
            ->where([ 'selected_ironmongery.UserId' => Auth::user()->id ,'selected_ironmongery.id'=>$val])->first();
        // $a = IronmongeryInfoModel::where(['UserId'=>Auth::user()->id,'id'=>$val])->orderBy('id','desc')->first();
        if(!empty($a)){
            $name[] = $a->Code.'-'.$a->Name;
            $price[] = $a->Price;
        }
    }

    $result = ['name'=>$name,'price'=>$price];
    return $result;
}

//Sreadec bom calculation
function BomCalculationSeadec($request,$userLoginId=null): void{
    $userIds = CompanyUsers(false,$userLoginId);
    if ($request->fireRating == 'FD30' || $request->fireRating == 'FD30s') {
        $fireRatingVal = 'FD30';
    } elseif ($request->fireRating == 'FD60' || $request->fireRating == 'FD60s') {
        $fireRatingVal = 'FD60';
    } else{
        $fireRatingVal = 'NFR';
    }

    $configurationDoor = configurationDoor($request->issingleconfiguration);
    $fireRatingDoor = fireRatingDoor($fireRatingVal);

    $version_id = QuotationVersion::where('quotation_id', $request->QuotationId)->where('id', $request->version_id)->value('version');
    //glazing beads
    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->where('VersionId',$version_id)->first();
    }

    $SelectedOption = SelectedOption::wherein('SelectedUserId', $userIds)->where('configurableitems',$request->issingleconfiguration)->get();

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId)){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('VersionId',$version_id)->where('itemId',$request->itemID)->delete();
    }

    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->first();
    }

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId) && $BOMCalculation->VersionId == 0){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->delete();
    }

    glazingBeadExport($request,$userIds,$userLoginId);

    //frame
    frameExport($request,$userIds,$userLoginId);

    //glass
    GlassExport($request,$userIds,$configurationDoor);

    //glazing system
    glazingExport($request,$userIds,$configurationDoor);

    //Intumescent Seal
    IntumescentExport($request,$userIds,$userLoginId);

    //Ironmongery Material Costs
    IronmongeryCostExport($request,$version_id,$userIds,$userLoginId);

    //Ironmongery & Machining Costs
    MachiningCostExport($request,$userIds,$userLoginId);

    //Leaf Set BesPoke
    if (!empty($request->issingleconfiguration) && !empty($request->lippingSpecies)) {
        if($request->issingleconfiguration == 5){
            $doorConfiguration = "Seadec";
        }

        $lipping_type = str_replace('_', ' ',  $request->lippingType);
        $selected_lipping_species = LippingSpecies::where('id', $request->lippingSpecies)->get()->first();
        if($selected_lipping_species->SpeciesName == ''){
            $selected_lipping_species->SpeciesName = 0;
        }

        if($request->decorativeGroves == 'Yes'){
            $groves = ', V Grooves, '.str_replace('_', ' ',  $request->grooveLocation).', '.$request->numberOfGroove.' No, '.$request->grooveWidth.'mm wide, '.$request->grooveDepth.'mm deep.';
        }else{
            $groves = '.';
        }

        $description = $doorConfiguration.'| '.$lipping_type.'| '.$request->lippingThickness.'mm /'.$selected_lipping_species->SpeciesName. '| '.$request->leafWidth1.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness;
        $lippingSpecies = getLippingSpeciesNearTheeknessValue($request->lippingThickness);
        $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->lippingSpecies)->where('selected_thickness','>=',$lippingSpecies)->get()->first();
        $door_core_size = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions);
        $door_core1 =  $door_core_size->selected_cost ?? 0;
        $unitcost1 = empty($unitcost) ? 0 : $unitcost->selected_price;
        $lm = 0;
        if ($request->doorsetType == 'DD') {
            if(!empty($request->adjustmentLeafWidth1) && !empty($request->adjustmentLeafHeightNoOP)){
                $lm = (($request->leafWidth1 / 1000)*  2) + (($request->leafHeightNoOP / 1000) * 2);
            }elseif(!empty($request->adjustmentLeafWidth1)){
                $lm = (($request->leafHeightNoOP / 1000) * 2);
            }elseif(!empty($request->adjustmentLeafHeightNoOP)){
                $lm = (($request->leafWidth1 / 1000) * 2);
            }
        } elseif (!empty($request->adjustmentLeafWidth1) && !empty($request->adjustmentLeafHeightNoOP)) {
            $lm = ($request->leafWidth1 / 1000) + ($request->leafHeightNoOP / 1000);
        } elseif(!empty($request->adjustmentLeafWidth1)){
            $lm = ($request->leafHeightNoOP / 1000);
        } elseif(!empty($request->adjustmentLeafHeightNoOP)){
            $lm = ($request->leafWidth1 / 1000);
        }

        $thickness_cost = ($request->lippingThickness *  $request->doorThickness * $unitcost1)/1000000;
        $door_core2 = 0;
        $lm2 = 0;
        $leafandhalfunitcost = 0;
        if($request->doorsetType == 'leaf_and_a_half'){
            $door_core_size2 = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions2);

            $door_core2 =  $door_core_size2->selected_cost ?? 0;

            if(!empty($request->adjustmentLeafWidth2) && !empty($request->adjustmentLeafHeightNoOP)){
                $lm2 = ($request->leafWidth2 / 1000) + ($request->leafHeightNoOP / 1000);
            }elseif(!empty($request->adjustmentLeafWidth2)){
                $lm2 = ($request->leafHeightNoOP / 1000);
            }elseif(!empty($request->adjustmentLeafHeightNoOP)){
                $lm2 = ($request->leafWidth2 / 1000);
            }

            $leafandhalfunitcost = ($door_core2) + ($lm2 * $thickness_cost);

            $description .= ' and '.$request->leafWidth2.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness.'| ' .$request->DoorDimensionsCode.', ' .$request->DoorDimensionsCode2;
        }else{
            $description .= '| ' .$request->DoorDimensionsCode;
        }

        $description .= '|'.$door_core1.'|'.$lm.'|'.$thickness_cost.'| - | - ';

        if($request->doorsetType == 'leaf_and_a_half'){

            $description .= '|'.$door_core2.'|'.$lm2.'|'.$thickness_cost .'| - | - ';
        }

        $category = 'LeafSetBesPoke';
        $frame_unit = 'Each';
        $unit_cost = (($door_core1) + ($lm * $thickness_cost)) + $leafandhalfunitcost;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost);
    } elseif ($request->issingleconfiguration == 5) {
        $doorConfiguration = "Seadec";
        $lipping_type = str_replace('_', ' ',  $request->lippingType);
        if($request->decorativeGroves == 'Yes'){
            $groves = ', V Grooves, '.str_replace('_', ' ',  $request->grooveLocation).', '.$request->numberOfGroove.' No, '.$request->grooveWidth.'mm wide, '.$request->grooveDepth.'mm deep.';
        }else{
            $groves = '.';
        }

        $description = $doorConfiguration. '| - | - |'.$request->leafWidth1.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness;
        $door_core_size = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions);
        $door_core1 =  $door_core_size->selected_cost ?? 0;
        $door_core2 = 0;
        if($request->doorsetType == 'leaf_and_a_half'){
            $door_core_size2 = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions2);

            $door_core2 =  $door_core_size2->selected_cost ?? 0;

            $description .= ' and '.$request->leafWidth2.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness.'| ' .$request->DoorDimensionsCode.', ' .$request->DoorDimensionsCode2;
        }else{
            $description .= '| ' .$request->DoorDimensionsCode;
        }

         $description .= '|'.$door_core1.'| - | - | - | - ';

        if($request->doorsetType == 'leaf_and_a_half'){

            $description .= '|'.$door_core2.'| - | - | - | - ';
        }

        $category = 'LeafSetBesPoke';
        $frame_unit = 'Each';
        $unit_cost = $door_core1 + $door_core2;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost);
    }


    //Accoustics
    AccousticsExport($request,$userIds);

    // General Labour Costs
    commonGeneralLabourCost($request,$userIds);
}

//MMM bom calculation
function MMMBomCalculation($request,$userLoginId=null): void{
    $userIds = CompanyUsers(false,$userLoginId);
    if ($request->fireRating == 'FD30' || $request->fireRating == 'FD30s') {
        $fireRatingVal = 'FD30';
    } elseif ($request->fireRating == 'FD60' || $request->fireRating == 'FD60s') {
        $fireRatingVal = 'FD60';
    } else{
        $fireRatingVal = 'NFR';
    }

    $configurationDoor = configurationDoor($request->issingleconfiguration);
    $fireRatingDoor = fireRatingDoor($fireRatingVal);

    $version_id = QuotationVersion::where('quotation_id', $request->QuotationId)->where('id', $request->version_id)->value('version');
    //glazing beads
    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->where('VersionId',$version_id)->first();
    }

    $SelectedOption = SelectedOption::wherein('SelectedUserId', $userIds)->where('configurableitems',$request->issingleconfiguration)->get();

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId)){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('VersionId',$version_id)->where('itemId',$request->itemID)->delete();
    }

    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->first();
    }

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId) && $BOMCalculation->VersionId == 0){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->delete();
    }

    glazingBeadExport($request,$userIds,$userLoginId);

    //frame
    frameExport($request,$userIds,$userLoginId);

    //glass
    GlassExport($request,$userIds,$configurationDoor);

    //glazing system
    glazingExport($request,$userIds,$configurationDoor);

    //Intumescent Seal
    IntumescentExport($request,$userIds,$userLoginId);

    //Ironmongery Material Costs
    IronmongeryCostExport($request,$version_id,$userIds,$userLoginId);

    //Ironmongery & Machining Costs
    MachiningCostExport($request,$userIds,$userLoginId);

    //Leaf Set BesPoke
    if (!empty($request->issingleconfiguration) && !empty($request->lippingSpecies)) {
        if($request->issingleconfiguration == 9){
            $doorConfiguration = "MMM";
        }

        $lipping_type = str_replace('_', ' ',  $request->lippingType);
        $selected_lipping_species = LippingSpecies::where('id', $request->lippingSpecies)->get()->first();
        if($selected_lipping_species->SpeciesName == ''){
            $selected_lipping_species->SpeciesName = 0;
        }

        if($request->decorativeGroves == 'Yes'){
            $groves = ', V Grooves, '.str_replace('_', ' ',  $request->grooveLocation).', '.$request->numberOfGroove.' No, '.$request->grooveWidth.'mm wide, '.$request->grooveDepth.'mm deep.';
        }else{
            $groves = '.';
        }

        $description = $doorConfiguration.'| '.$lipping_type.'| '.$request->lippingThickness.'mm /'.$selected_lipping_species->SpeciesName. '| '.$request->leafWidth1.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness;
        $lippingSpecies = getLippingSpeciesNearTheeknessValue($request->lippingThickness);
        $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->lippingSpecies)->where('selected_thickness','>=',$lippingSpecies)->get()->first();
        $door_core_size = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions);
        $door_core1 =  $door_core_size->selected_cost ?? 0;
        $unitcost1 = empty($unitcost) ? 0 : $unitcost->selected_price;
        $lm = 0;
        if ($request->doorsetType == 'DD') {
            if(!empty($request->adjustmentLeafWidth1) && !empty($request->adjustmentLeafHeightNoOP)){
                $lm = (($request->leafWidth1 / 1000)*  2) + (($request->leafHeightNoOP / 1000) * 2);
            }elseif(!empty($request->adjustmentLeafWidth1)){
                $lm = (($request->leafHeightNoOP / 1000) * 2);
            }elseif(!empty($request->adjustmentLeafHeightNoOP)){
                $lm = (($request->leafWidth1 / 1000) * 2);
            }
        } elseif (!empty($request->adjustmentLeafWidth1) && !empty($request->adjustmentLeafHeightNoOP)) {
            $lm = ($request->leafWidth1 / 1000) + ($request->leafHeightNoOP / 1000);
        } elseif(!empty($request->adjustmentLeafWidth1)){
            $lm = ($request->leafHeightNoOP / 1000);
        } elseif(!empty($request->adjustmentLeafHeightNoOP)){
            $lm = ($request->leafWidth1 / 1000);
        }

        $thickness_cost = ($request->lippingThickness *  $request->doorThickness * $unitcost1)/1000000;
        $door_core2 = 0;
        $lm2 = 0;
        $leafandhalfunitcost = 0;
        if($request->doorsetType == 'leaf_and_a_half'){
            $door_core_size2 = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions2);

            $door_core2 =  $door_core_size2->selected_cost ?? 0;

            if(!empty($request->adjustmentLeafWidth2) && !empty($request->adjustmentLeafHeightNoOP)){
                $lm2 = ($request->leafWidth2 / 1000) + ($request->leafHeightNoOP / 1000);
            }elseif(!empty($request->adjustmentLeafWidth2)){
                $lm2 = ($request->leafHeightNoOP / 1000);
            }elseif(!empty($request->adjustmentLeafHeightNoOP)){
                $lm2 = ($request->leafWidth2 / 1000);
            }

            $leafandhalfunitcost = ($door_core2) + ($lm2 * $thickness_cost);

            $description .= ' and '.$request->leafWidth2.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness.'| ' .$request->DoorDimensionsCode.', ' .$request->DoorDimensionsCode2;
        }else{
            $description .= '| ' .$request->DoorDimensionsCode;
        }

        $description .= '|'.$door_core1.'|'.$lm.'|'.$thickness_cost.'| - | - ';

        if($request->doorsetType == 'leaf_and_a_half'){

            $description .= '|'.$door_core2.'|'.$lm2.'|'.$thickness_cost .'| - | - ';
        }

        $category = 'LeafSetBesPoke';
        $frame_unit = 'Each';
        $unit_cost = (($door_core1) + ($lm * $thickness_cost)) + $leafandhalfunitcost;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost);
    } elseif ($request->issingleconfiguration == 9) {
        $doorConfiguration = "MMM";
        $lipping_type = str_replace('_', ' ',  $request->lippingType);
        if($request->decorativeGroves == 'Yes'){
            $groves = ', V Grooves, '.str_replace('_', ' ',  $request->grooveLocation).', '.$request->numberOfGroove.' No, '.$request->grooveWidth.'mm wide, '.$request->grooveDepth.'mm deep.';
        }else{
            $groves = '.';
        }

        $description = $doorConfiguration. '| - | - |'.$request->leafWidth1.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness;
        $door_core_size = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions);
        $door_core1 =  $door_core_size->selected_cost ?? 0;
        $door_core2 = 0;
        if($request->doorsetType == 'leaf_and_a_half'){
            $door_core_size2 = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions2);

            $door_core2 =  $door_core_size2->selected_cost ?? 0;

            $description .= ' and '.$request->leafWidth2.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness.'| ' .$request->DoorDimensionsCode.', ' .$request->DoorDimensionsCode2;
        }else{
            $description .= '| ' .$request->DoorDimensionsCode;
        }

         $description .= '|'.$door_core1.'| - | - | - | - ';

        if($request->doorsetType == 'leaf_and_a_half'){

            $description .= '|'.$door_core2.'| - | - | - | - ';
        }

        $category = 'LeafSetBesPoke';
        $frame_unit = 'Each';
        $unit_cost = $door_core1 + $door_core2;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost);
    }


    //Accoustics
    AccousticsExport($request,$userIds);

    // General Labour Costs
    commonGeneralLabourCost($request,$userIds);
}

function BOMUpdate($data, $configurableitems,$userLoginId=null): void{
    $UserId = $userLoginId ?? Auth::user()->id;
    $item = new Item();
    $item->itemID = $data->itemId;
    $item->QuotationId = $data->QuotationId;
    $item->version_id = $data->VersionId;
    $item->UserId = $UserId;
    $item->DoorQuantity = $data->DoorQuantity;
    $item->intumescentLeafType = $data->IntumescentLeafType;
    $item->ScallopedWidth = $data->ScallopedWidth;
    $item->ScallopedHeight = $data->ScallopedHeight;
    $item->DoorDimensionsCode2 = $data->DoorDimensionsCode2;
    //Main Options
    $item->doorType = $data->DoorType;
    $item->fireRating = $data->FireRating;
    $item->doorsetType = $data->DoorsetType;
    $item->swingType = $data->SwingType;
    $item->latchType = $data->LatchType;
    $item->Handing = $data->Handing;
    $item->OpensInwards = $data->OpensInwards;
    $item->COC = $data->COC;
    $item->tollerance = $data->Tollerance;
    $item->undercut = $data->Undercut;
    $item->floorFinish = $data->FloorFinish;
    $item->gap = $data->GAP;
    $item->frameThickness = $data->FrameThickness;
    $item->ironmongerySet = $data->IronmongerySet;
    $item->IronmongeryID = $data->IronmongeryID;
    //Door Dimensions & Door Leaf
    $item->LeafConstruction = $data->LeafConstruction;
    $item->DoorDimensions = $data->DoorDimensions;
    $item->DoorDimensions2 = $data->DoorDimensions2;
    $item->DoorDimensionsCode = $data->DoorDimensionsCode;
    $item->AdjustmentLeafWidth1 = $data->AdjustmentLeafWidth1;
    $item->AdjustmentLeafWidth2 = $data->AdjustmentLeafWidth2;
    $item->AdjustmentLeafHeightNoOP = $data->AdjustmentLeafHeightNoOP;
    $item->hinge1Location = $data->hinge1Location;
    $item->hinge2Location = $data->hinge2Location;
    $item->hinge3Location = $data->hinge3Location;
    $item->hinge4Location = $data->hinge4Location;
    $item->hingeCenterCheck = $data->hingeCenterCheck;
    $item->groovesNumber = $data->groovesNumber;
    $item->GroovesNumberLeaf2 = $data->GroovesNumberLeaf2;
    $item->DoorsetPrice = $data->DoorsetPrice;
    $item->sOWidth = $data->SOWidth;
    $item->sOHeight = $data->SOHeight;
    $item->sODepth = $data->SOWallThick;
    $item->leafWidth1 = $data->LeafWidth1;
    $item->leafWidth2 = $data->LeafWidth2;
    $item->leafHeightNoOP = $data->LeafHeight;
    $item->doorThickness = $data->LeafThickness;
    $item->doorLeafFacing = $data->DoorLeafFacing;
    $item->doorLeafFacingValue = $data->DoorLeafFacingValue;
    $item->doorLeafFinish = $data->DoorLeafFinish;
    $item->doorLeafFinishColor = $data->DoorLeafFinishColor;
    $item->SheenLevel = $data->SheenLevel;
    $item->decorativeGroves = $data->DecorativeGroves;
    $item->grooveLocation = $data->GrooveLocation;
    $item->grooveWidth = $data->GrooveWidth;
    $item->grooveDepth = $data->GrooveDepth;
    $item->maxNumberOfGroove = $data->MaxNumberOfGroove;
    $item->numberOfGroove = $data->NumberOfGroove;
    $item->numberOfVerticalGroove = $data->NumberOfVerticalGroove;
    $item->numberOfHorizontalGroove = $data->NumberOfHorizontalGroove;
    $item->DecorativeGrovesLeaf2 = $data->DecorativeGrovesLeaf2;
    $item->GrooveLocationLeaf2 = $data->GrooveLocationLeaf2;
    $item->IsSameAsDecorativeGroves1 = $data->IsSameAsDecorativeGroves1;
    $item->GrooveWidthLeaf2 = $data->GrooveWidthLeaf2;
    $item->GrooveDepthLeaf2 = $data->GrooveDepthLeaf2;
    $item->MaxNumberOfGrooveLeaf2 = $data->MaxNumberOfGrooveLeaf2;
    $item->NumberOfGrooveLeaf2 = $data->NumberOfGrooveLeaf2;
    $item->NumberOfVerticalGrooveLeaf2 = $data->NumberOfVerticalGrooveLeaf2;
    $item->NumberOfHorizontalGrooveLeaf2 = $data->NumberOfHorizontalGrooveLeaf2;

    //Vision Panel
    $item->leaf1VisionPanel = $data->Leaf1VisionPanel;
    $item->leaf1VisionPanelShape = $data->Leaf1VisionPanelShape;
    $item->visionPanelQuantity = $data->VisionPanelQuantity;
    $item->AreVPsEqualSizes = $data->AreVPsEqualSizesForLeaf1;
    $item->distanceFromTopOfDoor = $data->DistanceFromtopOfDoor;
    $item->distanceFromTheEdgeOfDoor = $data->DistanceFromTheEdgeOfDoor;
    $item->distanceBetweenVPs = $data->DistanceBetweenVPs;
    $item->vP1Width = $data->Leaf1VPWidth;
    $item->vP1Height1 = $data->Leaf1VPHeight1;
    $item->vP1Height2 = $data->Leaf1VPHeight2;
    $item->vP1Height3 = $data->Leaf1VPHeight3;
    $item->vP1Height4 = $data->Leaf1VPHeight4;
    $item->vP1Height5 = $data->Leaf1VPHeight5;
    $item->leaf1VpAreaSizeM2 = $data->Leaf1VPAreaSizem2;
    $item->leaf2VisionPanel = $data->Leaf2VisionPanel;
    $item->vpSameAsLeaf1 = $data->sVPSameAsLeaf1;
    $item->visionPanelQuantityforLeaf2 = $data->Leaf2VisionPanelQuantity;
    $item->AreVPsEqualSizesForLeaf2 =  $data->AreVPsEqualSizesForLeaf2;
    $item->distanceFromTopOfDoorforLeaf2 = $data->DistanceFromTopOfDoorForLeaf2;
    $item->distanceFromTheEdgeOfDoorforLeaf2 = $data->DistanceFromTheEdgeOfDoorforLeaf2;
    $item->distanceBetweenVPsforLeaf2 = $data->DistanceBetweenVp;
    $item->vP2Width = $data->Leaf2VPWidth;
    $item->vP2Height1 = $data->Leaf2VPHeight1;
    $item->vP2Height2 = $data->Leaf2VPHeight2;
    $item->vP2Height3 = $data->Leaf2VPHeight3;
    $item->vP2Height4 = $data->Leaf2VPHeight4;
    $item->vP2Height5 = $data->Leaf2VPHeight5;
    $item->lazingIntegrityOrInsulationIntegrity = $data->GlassIntegrity;
    $item->glassType = $data->GlassType;
    $item->glassThickness = $data->GlassThickness;
    $item->glazingSystems = $data->GlazingSystems;
    $item->glazingSystemsThickness = $data->GlazingSystemThickness;
    $item->glazingBeads = $data->GlazingBeads;
    $item->glazingBeadsThickness = $data->GlazingBeadsThickness;
    $item->glazingBeadsWidth = $data->glazingBeadsWidth;
    $item->glazingBeadsHeight = $data->glazingBeadsHeight;
    $item->glazingBeadsFixingDetail = $data->glazingBeadsFixingDetail;
    $item->glazingBeadSpecies = $data->GlazingBeadSpecies;
    $item->glazingBeadFinish = $data->GlazingBeadFinish;
    $item->glazingBeadFinishColor = $data->GlazingBeadFinishColor;

    //Frame
    $item->frameMaterial = $data->FrameMaterial;
    $item->frameType = $data->FrameType;
    // streboard
    $item->plantonStopWidth = $data->PlantonStopWidth;
    $item->plantonStopHeight = $data->PlantonStopHeight;
    // streboard
    $item->rebatedWidth = $data->RebatedWidth;
    $item->rebatedHeight = $data->RebatedHeight;
    //halspan
    // $item->standardWidth = $data->QuotationId;
    // $item->standardHeight = $data->QuotationId;
    $item->frameWidth = $data->FrameWidth;
    $item->frameHeight = $data->FrameHeight;
    $item->headframeThickness = $data->HeadFrameThickness;
    $item->bottomframeThickness = $data->BottomFrameThickness;
    $item->frameDepth = $data->FrameDepth;
    $item->frameFinish = $data->FrameFinish;
    $item->framefinishColor = $data->FrameFinishColor;
    $item->extLiner = $data->ExtLiner;
    $item->frameCostuction = $data->DoorFrameConstruction;
    $item->extLinerValue = $data->ExtLinerValue;
    $item->extLinerSize = $data->extLinerSize;
    $item->extLinerThickness = $data->ExtLinerThickness;
    $item->ironmongerySet = $data->IronmongerySet;
    $item->IronmongeryID = $data->IronmongeryID;
    $item->specialFeatureRefs = $data->SpecialFeatureRefs;

    //Over Panel Section
    $item->overpanel = $data->Overpanel;
    $item->oPWidth = $data->OPWidth;
    $item->oPHeigth = $data->OPHeigth;
    $item->opTransom = $data->OPTransom;
    $item->transomThickness = $data->TransomThickness;
    $item->opGlassIntegrity = $data->opGlassIntegrity;
    $item->opGlassType = $data->OPGlassType;
    //
    $item->opglassThickness = $data->OPGlassThickness;
    $item->opglazingSystems = $data->OPGlazingSystems;
    $item->opglazingSystemsThickness =$data->OPGlazingSystemsThickness;
    //
    $item->opGlazingBeads = $data->OPGlazingBeads;
    //
    $item->opglazingBeadsThickness = $data->OPGlazingBeadsThickness;
    $item->opglazingBeadsHeight = $data->OPGlazingBeadsHeight;     // confusion
    $item->opglazingBeadsFixingDetail = $data->OPGlazingBeadsFixingDetail;
    //
    $item->opGlazingBeadSpecies = $data->OPGlazingBeadSpecies;
    $item->OpBeadThickness = $data->OpBeadThickness;
    $item->OpBeadHeight = $data->OpBeadHeight;

    //Side Light
    $item->sideLight1 = $data->SideLight1;
    $item->sideLight1GlassType = $data->SideLight1GlassType;
    //
    $item->sideLight1GlassThickness = $data->SideLight1GlassThickness;
    $item->sideLight1GlazingSystems = $data->SideLight1GlazingSystems;
    $item->sideLight1GlazingSystemsThickness = $data->SideLight1GlazingSystemsThickness;
    //
    $item->SideLight1BeadingType = $data->BeadingType;
    //
    $item->sideLight1GlazingBeadsThickness = $data->SideLight1GlazingBeadsThickness;
    $item->sideLight1GlazingBeadsWidth = $data->SideLight1GlazingBeadsWidth;
    $item->sideLight1GlazingBeadsFixingDetail = $data->SideLight1GlazingBeadsFixingDetail;
    //
    $item->SideLight1GlazingBeadSpecies = $data->SL1GlazingBeadSpecies;
    $item->SL1Width = $data->SL1Width;
    $item->SL1Height = $data->SL1Height;
    $item->SL1Depth = $data->SL1Depth;
    $item->SL1Transom = $data->SL1Transom;
    $item->sideLight2 = $data->SideLight2;
    $item->copyOfSideLite1 = $data->DoYouWantToCopySameAsSL1;
    $item->SideLight2GlassType = $data->SideLight2GlassType;
    //
    $item->sideLight2GlassThickness = $data->SideLight2GlassThickness;
    $item->sideLight2GlazingSystems = $data->SideLight2GlazingSystems;
    $item->sideLight2GlazingSystemsThickness = $data->SideLight2GlazingSystemsThickness;
    //
    $item->SideLight2BeadingType = $data->SideLight2BeadingType;
    //
    $item->sideLight2GlazingBeadsThickness = $data->SideLight2GlazingBeadsThickness;
    $item->sideLight2GlazingBeadsWidth = $data->SideLight2GlazingBeadsWidth;
    $item->sideLight2GlazingBeadsFixingDetail = $data->SideLight2GlazingBeadsFixingDetail;
    //
    $item->SideLight2GlazingBeadSpecies = $data->SideLight2GlazingBeadSpecies;
    $item->SL2Width = $data->SL2Width;
    $item->SL2Height = $data->SL2Height;
    $item->SL2Depth = $data->SL2Depth;
    $item->SL2Transom = $data->SL2Transom;
    $item->SLtransomHeightFromTop = $data->SLtransomHeightFromTop;
    $item->SLtransomThickness = $data->SLtransomThickness;
    $item->SlBeadThickness = $data->SlBeadThickness;
    $item->SlBeadHeight = $data->SlBeadHeight;
    $item->Sl2BeadThickness = $data->Sl2BeadThickness;
    $item->Sl2BeadHeight = $data->Sl2BeadHeight;

    //Lipping And Intumescent
    $item->lippingType = $data->LippingType;
    $item->lippingThickness = $data->LippingThickness;
    $item->lippingSpecies = $data->LippingSpecies;
    $item->meetingStyle = $data->MeetingStyle;
    $item->scallopedLippingThickness = $data->ScallopedLippingThickness;
    $item->flatLippingThickness = $data->FlatLippingThickness;
    $item->rebatedLippingThickness = $data->RebatedLippingThickness;
    $item->coreWidth1 = $data->CoreWidth1;
    $item->coreWidth2 = $data->CoreWidth2;
    $item->coreHeight = $data->CoreHeight;
    $item->intumescentSealType = $data->IntumescentLeapingSealType;
    $item->intumescentSealLocation = $data->IntumescentLeapingSealLocation;
    $item->intumescentSealColor = $data->IntumescentLeapingSealColor;
    $item->intumescentSealArrangement = $data->IntumescentLeapingSealArrangement;
    $item->intumescentSealMeetingEdges = $data->intumescentSealMeetingEdges;

    //Accoustics
    $item->accoustics = $data->Accoustics;
    $item->rWdBRating = $data->rWdBRating;
    $item->perimeterSeal1 = $data->perimeterSeal1;
    $item->perimeterSeal2 = $data->perimeterSeal2;
    // $item->thresholdSeal1 = $data->thresholdSeal1;
    // $item->thresholdSeal2 = $data->thresholdSeal2;
    $item->accousticsmeetingStiles = $data->AccousticsMeetingStiles;

    //Architrave
    $item->Architrave = $data->Architrave;
    $item->architraveMaterial = $data->ArchitraveMaterial;
    $item->architraveType = $data->ArchitraveType;
    $item->architraveWidth = $data->ArchitraveWidth;
    $item->architraveHeight = $data->ArchitraveHeight;
    $item->architraveFinish = $data->ArchitraveFinish;
    $item->architraveFinishcolor = $data->ArchitraveFinishColor;
    $item->architraveSetQty = $data->ArchitraveSetQty;
    $item->FrameOnOff = $data->FrameOnOff;
    $item->issingleconfiguration = $data->configurableitems;

    match ($data->configurableitems) {
        4 => BomCalculationVicaima($item,$userLoginId),
        5 => BomCalculationSeadec($item,$userLoginId),
        6 => BomCalculationDeanta($item,$userLoginId),
        2 => HalspanBomCalculation($item,$userLoginId),
        7 => FlamebreakBomCalculation($item,$userLoginId),
        8 => StredorBomCalculation($item,$userLoginId),
        9 => MMMBomCalculation($item,$userLoginId),
        default => BomCalculation($item,$userLoginId),
    };

}

/**
 * Scale an item's leaf_price_delta when the quote's currency changes.
 *
 * The quote schedule displays leaf_price_delta (when non-zero) in preference to
 * DoorsetPrice, but the currency recalc used to update only DoorsetPrice, so the
 * screen never moved on a currency switch. leaf_price_delta is treated as the value
 * in the user's base currency; here we simply multiply it by (newRate / oldRate) so
 * GBP->EUR scales it up and EUR->GBP returns it to the exact base value. Using a pure
 * ratio (rather than recomputing from the BOM) keeps the manually-adjusted amount
 * intact and makes currency toggling fully reversible.
 */
function recalcLeafPriceDelta($data, $userLoginId = null, $existCurrency = null): void {
    $leafDelta = floatval($data->leaf_price_delta ?? 0);
    if ($leafDelta == 0) {
        return; // no leaf price to scale
    }

    $UserId  = $userLoginId ?? Auth::user()->id;
    $setting = SettingCurrency::where('UserId', $UserId)->first();
    $base    = empty($setting) ? '£_GBP' : $setting->currency;
    $rate    = $setting->SetCurrencyRate ?? 1;

    $newCurrency = Quotation::where('id', $data->QuotationId)->value('Currency');

    // Any currency other than the user's base currency uses SetCurrencyRate; base = 1.
    $oldRate = (empty($existCurrency) || $existCurrency == $base) ? 1 : $rate;
    $newRate = (empty($newCurrency)   || $newCurrency   == $base) ? 1 : $rate;
    if ($oldRate == 0) {
        $oldRate = 1; // guard against divide-by-zero
    }

    $scaled = round($leafDelta * ($newRate / $oldRate), 2);

    Item::where('itemId', $data->itemId)->update([
        'leaf_price_delta' => $scaled,
    ]);
}

function BomCalculationDeanta($request,$userLoginId=null): void{
    $userIds = CompanyUsers(false,$userLoginId);
    if ($request->fireRating == 'FD30' || $request->fireRating == 'FD30s') {
        $fireRatingVal = 'FD30';
    } elseif ($request->fireRating == 'FD60' || $request->fireRating == 'FD60s') {
        $fireRatingVal = 'FD60';
    } else{
        $fireRatingVal = 'NFR';
    }

    $configurationDoor = configurationDoor($request->issingleconfiguration);
    $fireRatingDoor = fireRatingDoor($fireRatingVal);

    $version_id = QuotationVersion::where('quotation_id', $request->QuotationId)->where('id', $request->version_id)->value('version');
    //glazing beads
    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->where('VersionId',$version_id)->first();
    }

    $SelectedOption = SelectedOption::wherein('SelectedUserId', $userIds)->where('configurableitems',$request->issingleconfiguration)->get();

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId)){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('VersionId',$version_id)->where('itemId',$request->itemID)->delete();
    }

    $BOMCalculation = '';
    if(!empty($request->itemID)){
        $BOMCalculation = BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->first();
    }

    if(!empty($BOMCalculation->itemId) && !empty($BOMCalculation->QuotationId) && $BOMCalculation->VersionId == 0){
        BOMCalculation::where('QuotationId',$request->QuotationId)->where('itemId',$request->itemID)->delete();
    }

    glazingBeadExport($request,$userIds,$userLoginId);

    //frame
    frameExport($request,$userIds,$userLoginId);

    //glass
    GlassExport($request,$userIds,$configurationDoor);

    //glazing system
    glazingExport($request,$userIds,$configurationDoor);

    //Intumescent Seal
    IntumescentExport($request,$userIds,$userLoginId);

    //Ironmongery Material Costs
    IronmongeryCostExport($request,$version_id,$userIds,$userLoginId);

    //Ironmongery & Machining Costs
    MachiningCostExport($request,$userIds,$userLoginId);

    //Leaf Set BesPoke
    if (!empty($request->issingleconfiguration) && !empty($request->lippingSpecies)) {
        if($request->issingleconfiguration == 6){
            $doorConfiguration = "Deanta";
        }

        $lipping_type = str_replace('_', ' ',  $request->lippingType);
        $selected_lipping_species = LippingSpecies::where('id', $request->lippingSpecies)->get()->first();
        if($selected_lipping_species->SpeciesName == ''){
            $selected_lipping_species->SpeciesName = 0;
        }

        if($request->decorativeGroves == 'Yes'){
            $groves = ', V Grooves, '.str_replace('_', ' ',  $request->grooveLocation).', '.$request->numberOfGroove.' No, '.$request->grooveWidth.'mm wide, '.$request->grooveDepth.'mm deep.';
        }else{
            $groves = '.';
        }

        $description = $doorConfiguration.'| '.$lipping_type.'| '.$request->lippingThickness.'mm /'.$selected_lipping_species->SpeciesName. '| '.$request->leafWidth1.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness;
        $lippingSpecies = getLippingSpeciesNearTheeknessValue($request->lippingThickness);
        $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->lippingSpecies)->where('selected_thickness','>=',$lippingSpecies)->get()->first();
        $door_core_size = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions);
        $door_core1 =  $door_core_size->selected_cost ?? 0;
        $unitcost1 = empty($unitcost) ? 0 : $unitcost->selected_price;
        $lm = 0;
        if ($request->doorsetType == 'DD') {
            if(!empty($request->adjustmentLeafWidth1) && !empty($request->adjustmentLeafHeightNoOP)){
                $lm = (($request->leafWidth1 / 1000)*  2) + (($request->leafHeightNoOP / 1000) * 2);
            }elseif(!empty($request->adjustmentLeafWidth1)){
                $lm = (($request->leafHeightNoOP / 1000) * 2);
            }elseif(!empty($request->adjustmentLeafHeightNoOP)){
                $lm = (($request->leafWidth1 / 1000) * 2);
            }
        } elseif (!empty($request->adjustmentLeafWidth1) && !empty($request->adjustmentLeafHeightNoOP)) {
            $lm = ($request->leafWidth1 / 1000) + ($request->leafHeightNoOP / 1000);
        } elseif(!empty($request->adjustmentLeafWidth1)){
            $lm = ($request->leafHeightNoOP / 1000);
        } elseif(!empty($request->adjustmentLeafHeightNoOP)){
            $lm = ($request->leafWidth1 / 1000);
        }

        $thickness_cost = ($request->lippingThickness *  $request->doorThickness * $unitcost1)/1000000;
        $door_core2 = 0;
        $lm2 = 0;
        $leafandhalfunitcost = 0;
        if($request->doorsetType == 'leaf_and_a_half'){
            $door_core_size2 = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions2);

            $door_core2 =  $door_core_size2->selected_cost ?? 0;

            if(!empty($request->adjustmentLeafWidth2) && !empty($request->adjustmentLeafHeightNoOP)){
                $lm2 = ($request->leafWidth2 / 1000) + ($request->leafHeightNoOP / 1000);
            }elseif(!empty($request->adjustmentLeafWidth2)){
                $lm2 = ($request->leafHeightNoOP / 1000);
            }elseif(!empty($request->adjustmentLeafHeightNoOP)){
                $lm2 = ($request->leafWidth2 / 1000);
            }

            $leafandhalfunitcost = ($door_core2) + ($lm2 * $thickness_cost);

            $description .= ' and '.$request->leafWidth2.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness.'| ' .$request->DoorDimensionsCode.', ' .$request->DoorDimensionsCode2;
        }else{
            $description .= '| ' .$request->DoorDimensionsCode;
        }

        $description .= '|'.$door_core1.'|'.$lm.'|'.$thickness_cost.'| - | - ';

        if($request->doorsetType == 'leaf_and_a_half'){

            $description .= '|'.$door_core2.'|'.$lm2.'|'.$thickness_cost .'| - | - ';
        }

        $category = 'LeafSetBesPoke';
        $frame_unit = 'Each';
        $unit_cost = (floatval($door_core1) + (floatval($lm) * floatval($thickness_cost))) + floatval($leafandhalfunitcost);
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost);
    } elseif ($request->issingleconfiguration == 6) {
        $doorConfiguration = "Deanta";
        $lipping_type = str_replace('_', ' ',  $request->lippingType);
        if($request->decorativeGroves == 'Yes'){
            $groves = ', V Grooves, '.str_replace('_', ' ',  $request->grooveLocation).', '.$request->numberOfGroove.' No, '.$request->grooveWidth.'mm wide, '.$request->grooveDepth.'mm deep.';
        }else{
            $groves = '.';
        }

        $description = $doorConfiguration. '| - | - |'.$request->leafWidth1.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness;
        $door_core_size = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions);
        $door_core1 = (float) ($door_core_size->selected_cost ?? 0);
        $door_core2 = 0;
        if($request->doorsetType == 'leaf_and_a_half'){
            $door_core_size2 = getDoorDimensionFirstVicaimaData($userIds,$request->issingleconfiguration,$fireRatingVal,$request->DoorDimensions2);

            $door_core2 = (float) ($door_core_size2->selected_cost ?? 0);

            $description .= ' and '.$request->leafWidth2.' x '.$request->leafHeightNoOP.' x '.$request->doorThickness.'| ' .$request->DoorDimensionsCode.', ' .$request->DoorDimensionsCode2;
        }else{
            $description .= '| ' .$request->DoorDimensionsCode;
        }

        $description .= '|'.$door_core1.'| - | - | - | - ';

        if($request->doorsetType == 'leaf_and_a_half'){

            $description .= '|'.$door_core2.'| - | - | - | - ';
        }

        $category = 'LeafSetBesPoke';
        $frame_unit = 'Each';
        $unit_cost = $door_core1 + $door_core2;
        SaveBOMCalculation($userIds, $request, $category, $frame_unit, $description, $unit_cost);
    }


    //Accoustics
    AccousticsExport($request,$userIds);

    // General Labour Costs
    commonGeneralLabourCost($request,$userIds);
}

function saveScreenBOMCalculation($userLoginId, $request,$description,$Qty,$QTYOfScreenType,$unit,$unit_cost,$total_cost,$category): void{
    $userIds = CompanyUsers(true,$userLoginId);

    $version_id = QuotationVersion::where('quotation_id', $request->QuotationId)->where('id', $request->VersionId)->value('version');
    if(empty($version_id)){
        $version_id = 0;
    }

    $quotation = Quotation::findOrFail($request->QuotationId);

    $currencyPrice = getCurrencyRate($request->QuotationId,$quotation->UserId);

    $items = SideScreenItem::where('QuotationId',$request->QuotationId)->get();

    $marginData = BOMSetting::whereIn('UserId', $userIds)->first();
    $margin = 0;
    if ($marginData) {
        $isMargin = ($marginData->MarginMarkup == 'Margin');
        if ($category == 'GeneralLabourCosts') {
            $margin = $isMargin ? $marginData->margin_for_labour : $marginData->markup_for_labour;
        } else {
            $margin = $isMargin ? $marginData->margin_for_material : $marginData->markup_for_material;
        }
    }else{
        $marginData->MarginMarkup = 'Margin';
    }

    $marginDiscount = discountQuotationValue($request->QuotationId,$request->VersionId);
    if($marginDiscount != 0){
        $margin += $marginDiscount;
    }

    $bom_calculation = new ScreenBOMCalculation();
    $bom_calculation->Category = $category;
    $bom_calculation->Description = $description;
    $bom_calculation->Unit = $unit;
    $bom_calculation->QuotationId = $request->QuotationId;
    $bom_calculation->ScreenId = $request->id;
    $bom_calculation->VersionId = $version_id;
    $bom_calculation->ScreenType =$request->ScreenType;
    $bom_calculation->LMPerDoorType = round($Qty,2);
    $bom_calculation->QuantityOfDoorTypes = $QTYOfScreenType;
    $bom_calculation->UnitCost = round(($unit_cost * $currencyPrice),2);
    $bom_calculation->TotalCost = round(($total_cost * $currencyPrice),2);
    $bom_calculation->UnitPriceSell = round((($unit_cost * $currencyPrice) / (1- ($margin/100))),2);
    $bom_calculation->GTSellPrice = round((($total_cost * $currencyPrice) /(1 - ($margin/100))),2);
    $bom_calculation->Margin = round($margin,2);
    $bom_calculation->MarginMarkup = $marginData->MarginMarkup;
    $bom_calculation->save();
}

function sideScreenBOM($request,$userLoginId=null): void{
    $userIds = CompanyUsers(true,$userLoginId);
    $FireRating = $request->FireRating;
    if($FireRating == 'IGU 0-0'){
        $FireRating = '0-0';
    }elseif($FireRating == 'IGU 30-0'){
        $FireRating = '30-0';
    }elseif($FireRating == 'IGU 30-30'){
        $FireRating = '30-30';
    }

    $version_id = QuotationVersion::where('quotation_id', $request->QuotationId)->where('id', $request->VersionId)->value('version');
    //glazing beads
    $ScreenBOMCalculation = '';
    if(!empty($request->id)){
        $ScreenBOMCalculation = ScreenBOMCalculation::where('QuotationId',$request->QuotationId)->where('ScreenId',$request->id)->where('VersionId',$version_id)->first();
    }

    if(!empty($ScreenBOMCalculation->ScreenId) && !empty($ScreenBOMCalculation->QuotationId)){
        ScreenBOMCalculation::where('QuotationId',$request->QuotationId)->where('VersionId',$version_id)->where('ScreenId',$request->id)->delete();
    }

    $ScreenBOMCalculation = '';
    if(!empty($request->id)){
        $ScreenBOMCalculation = ScreenBOMCalculation::where('QuotationId',$request->QuotationId)->where('ScreenId',$request->id)->first();
    }

    if(!empty($ScreenBOMCalculation->ScreenId) && !empty($ScreenBOMCalculation->QuotationId) && $ScreenBOMCalculation->VersionId == 0){
        ScreenBOMCalculation::where('QuotationId',$request->QuotationId)->where('ScreenId',$request->id)->delete();
    }

    $QTYOfScreenType = SideScreenItemMaster::where('ScreenId',$request->id)->get()->count();
    if(empty($QTYOfScreenType)){
        $QTYOfScreenType = 1;
    }

    if(empty($request->TransomQuantity)){
        $request->TransomQuantity = 0;
    }

    if(empty($request->MullionQuantity)){
        $request->MullionQuantity = 0;
    }

    //screen glazing beads
    if(!empty($request->GlazingBeadShape) && !empty($request->GlazingBeadMaterial) && !empty($request->Finish) &&  !empty($request->GlazingBeadWidth) &&  !empty($request->GlazingBeadHeight)){
        $TransomQuantity = $request->TransomQuantity + 1;
        $MullionQuantity = $request->MullionQuantity + 1;
        $alphabet = range('A', 'D'); // For row labels (A, B, C)
        for ($i = 0; $i < $TransomQuantity; $i++) {
            for ($j = 1; $j <= $MullionQuantity; $j++) {

                $ScreenType = $request->ScreenType;
                $glasspane = $alphabet[$i] . $j;
                $GlazingBeadShape = $request->GlazingBeadShape;
                $GlazingBeadMaterial = lippingName($request->GlazingBeadMaterial);
                $Finish = $request->Finish;
                $GlazingBeadWidth = $request->GlazingBeadWidth;
                $GlazingBeadHeight = $request->GlazingBeadHeight;

                // Map glass pane identifiers to their respective width and height properties
                $glassPaneMap = [
                    'A1' => ['width' => 'GlassPane1Width', 'height' => 'GlassPane1Height'],
                    'A2' => ['width' => 'GlassPane2Width', 'height' => 'GlassPane2Height'],
                    'A3' => ['width' => 'GlassPane3Width', 'height' => 'GlassPane3Height'],
                    'A4' => ['width' => 'GlassPane4Width', 'height' => 'GlassPane4Height'],
                    'B1' => ['width' => 'GlassPane5Width', 'height' => 'GlassPane5Height'],
                    'B2' => ['width' => 'GlassPane6Width', 'height' => 'GlassPane6Height'],
                    'B3' => ['width' => 'GlassPane7Width', 'height' => 'GlassPane7Height'],
                    'B4' => ['width' => 'GlassPane8Width', 'height' => 'GlassPane8Height'],
                    'C1' => ['width' => 'GlassPane9Width', 'height' => 'GlassPane9Height'],
                    'C2' => ['width' => 'GlassPane10Width', 'height' => 'GlassPane10Height'],
                    'C3' => ['width' => 'GlassPane11Width', 'height' => 'GlassPane11Height'],
                    'C4' => ['width' => 'GlassPane12Width', 'height' => 'GlassPane12Height'],
                    'D1' => ['width' => 'GlassPane13Width', 'height' => 'GlassPane13Height'],
                    'D2' => ['width' => 'GlassPane14Width', 'height' => 'GlassPane14Height'],
                    'D3' => ['width' => 'GlassPane15Width', 'height' => 'GlassPane15Height'],
                    'D4' => ['width' => 'GlassPane16Width', 'height' => 'GlassPane16Height'],
                    // Add more mappings as needed
                ];

                // Check if the glass pane exists in the map
                if (isset($glassPaneMap[$glasspane])) {
                    $GlassPaneWidth = $request->{$glassPaneMap[$glasspane]['width']};
                    $GlassPaneHeight = $request->{$glassPaneMap[$glasspane]['height']};
                }else {
                    $GlassPaneWidth = 0;
                    $GlassPaneHeight = 0;
                }

                $description = sprintf('%s|%s| %s| %s| %s| %s| %s| %s| %s', $ScreenType, $glasspane, $GlazingBeadShape, $GlazingBeadMaterial, $Finish, $GlazingBeadWidth, $GlazingBeadHeight, $GlassPaneWidth, $GlassPaneHeight);

                $screenQty = 1;
                $Qty = 1;

                $glazingBeadsThickness = getLippingSpeciesNearTheeknessValue($request->GlazingBeadHeight);

                $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->GlazingBeadMaterial)->where('selected_thickness','>=',$glazingBeadsThickness)->get()->first();
                if($unitcost){
                    $selected_price = $unitcost->selected_price;
                } else {
                    $selected_price = 0;
                }

                $PricePerLM = ($GlazingBeadWidth * $GlazingBeadHeight * $selected_price) / 1000000;

                $LM = (($GlassPaneWidth + $GlassPaneWidth + $GlassPaneHeight + $GlassPaneHeight) * 2)/1000;

                $unit_cost = $PricePerLM * $LM;
                $total_cost = $unit_cost * $QTYOfScreenType;

                saveScreenBOMCalculation($userLoginId, $request,$description,$Qty,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GlazingBeads');
            }
        }
    }

    //frame
    if(!empty($request->ScreenType) && !empty($request->FrameMaterial) && !empty($request->Finish) &&  !empty($request->FrameDepth) &&  !empty($request->FrameWidth) &&  !empty($request->FrameThickness)){
        $screenNumber = $request->screenNumber;
        $ScreenType = $request->ScreenType;
        $FrameMF = lippingName($request->FrameMaterial);
        $Finish = $request->Finish;
        $FrameDimensions = [
            'Head' => $request->FrameWidth . ' x ' . $request->FrameDepth . ' x ' . $request->FrameThickness,
            'Bottom' => $request->FrameWidth . ' x ' . $request->FrameDepth . ' x ' . $request->FrameThickness,
            'Sides' => $request->FrameHeight . ' x ' . $request->FrameDepth . ' x ' . $request->FrameThickness,
        ];
        $Quantities = [
            'Head' => 1,
            'Bottom' => 1,
            'Sides' => 2,
        ];
        $LM = [
            'Head' => $request->FrameWidth/1000,
            'Bottom' => $request->FrameWidth/1000,
            'Sides' => ($request->FrameHeight * 2)/1000,
        ];

        foreach (['Head', 'Bottom', 'Sides'] as $FrameLocation) {
            $Qty = $Quantities[$FrameLocation];
            $screenDim = $FrameDimensions[$FrameLocation];
            $LMData = $LM[$FrameLocation];

            $description = sprintf('%s | %s | %s | %s | %s | %s', $ScreenType, $FrameLocation, $FrameMF, $Finish, $screenDim, $Qty);

            $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->FrameMaterial)->get()->first();

            $unit_cost = ($request->FrameThickness * $request->FrameDepth * ($unitcost->selected_price ?? 0)) / 1000000;
            $total_cost = $unit_cost * $LMData * $QTYOfScreenType;

            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Metre',$unit_cost,$total_cost,'Frame');

        }

        if(!empty($request->TransomQuantity) && ($request->TransomQuantity != 0)){
            $TransomQuantity = $request->TransomQuantity;
            for ($i = 1; $i <= $TransomQuantity; $i++) {
                $FrameLocation = 'Transom'.$i;
                $Qty = 1;
                $TransomThickness ='Transom'.$i.'Thickness';
                $screenDim = $request->TransomWidth1.' x '.$request->TransomDepth.' x '.$request->$TransomThickness;
                $FrameMF = lippingName($request->TransomMaterial);

                $LMData = $request->TransomWidth1 / 1000;

                $description = sprintf('%s | %s | %s | %s | %s | %d', $ScreenType, $FrameLocation, $FrameMF, $Finish, $screenDim, $Qty);

                $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->TransomMaterial)->get()->first();

                $unit_cost = ($request->$TransomThickness * $request->TransomDepth * ($unitcost->selected_price ?? 0)) / 1000000;
                $total_cost = $unit_cost * $LMData * $QTYOfScreenType;

                saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Metre',$unit_cost,$total_cost,'Frame');
            }
        }

        if(!empty($request->MullionQuantity) && ($request->MullionQuantity != 0)){
            $MullionQuantity = $request->MullionQuantity;
            for ($i = 1; $i <= $MullionQuantity; $i++) {
                $FrameLocation = 'Mullion'.$i;
                $Qty = 1;
                $MullionThickness ='Mullion'.$i.'Thickness';
                $screenDim = $request->MullionHeight1.' x '.$request->FrameDepth.' x '.$request->$MullionThickness;
                $FrameMF = lippingName($request->MullionMaterial);
                $LMData = $request->MullionHeight1 / 1000;

                $description = sprintf('%s | %s | %s | %s | %s | %d', $ScreenType, $FrameLocation, $FrameMF, $Finish, $screenDim, $Qty);

                $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->MullionMaterial)->get()->first();

                $unit_cost = ($request->$MullionThickness * $request->FrameDepth * ($unitcost->selected_price ?? 0)) / 1000000;
                $total_cost = $unit_cost * $LMData * $QTYOfScreenType;

                saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Metre',$unit_cost,$total_cost,'Frame');
            }
        }

        if(!empty($request->SubFrameMaterial) && !empty($request->SubFrameBottomThickness)){
            $FrameLocation = 'SubFrame Bottom';
            $FrameMF = lippingName($request->SubFrameMaterial);
            $screenDim = $request->FrameWidth.' x '.$request->FrameDepth.' x '.$request->SubFrameBottomThickness;
            $Qty = 1;

            $LMData = $request->SubFrameBottomWidth / 1000;

            $description = sprintf('%s | %s | %s | %s | %s | %d', $ScreenType, $FrameLocation, $FrameMF, $Finish, $screenDim, $Qty);

            $unitcost = SelectedLippingSpeciesItems::wherein('selected_user_id',$userIds)->where('selected_lipping_species_id',$request->SubFrameMaterial)->get()->first();

            $unit_cost = ($request->FrameThickness * $request->FrameDepth * ($unitcost->selected_price ?? 0)) / 1000000;
            $total_cost = $unit_cost * $LMData * $QTYOfScreenType;

            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Metre',$unit_cost,$total_cost,'Frame');
        }
    }

    //side screen Glass
    $TransomQuantity = $request->TransomQuantity + 1;
    $MullionQuantity = $request->MullionQuantity + 1;
    $alphabet = range('A', 'D'); // For row labels (A, B, C)
    for ($i = 0; $i < $TransomQuantity; $i++) {
        for ($j = 1; $j <= $MullionQuantity; $j++) {

            $ScreenType = $request->ScreenType;
            $glasspane = $alphabet[$i] . $j;
            $glassType = $request->SinglePane;
            // Map glass pane identifiers to their respective width and height properties
            $glassPaneMap = [
                'A1' => ['width' => 'GlassPane1Width', 'height' => 'GlassPane1Height'],
                'A2' => ['width' => 'GlassPane2Width', 'height' => 'GlassPane2Height'],
                'A3' => ['width' => 'GlassPane3Width', 'height' => 'GlassPane3Height'],
                'A4' => ['width' => 'GlassPane4Width', 'height' => 'GlassPane4Height'],
                'B1' => ['width' => 'GlassPane5Width', 'height' => 'GlassPane5Height'],
                'B2' => ['width' => 'GlassPane6Width', 'height' => 'GlassPane6Height'],
                'B3' => ['width' => 'GlassPane7Width', 'height' => 'GlassPane7Height'],
                'B4' => ['width' => 'GlassPane8Width', 'height' => 'GlassPane8Height'],
                'C1' => ['width' => 'GlassPane9Width', 'height' => 'GlassPane9Height'],
                'C2' => ['width' => 'GlassPane10Width', 'height' => 'GlassPane10Height'],
                'C3' => ['width' => 'GlassPane11Width', 'height' => 'GlassPane11Height'],
                'C4' => ['width' => 'GlassPane12Width', 'height' => 'GlassPane12Height'],
                'D1' => ['width' => 'GlassPane13Width', 'height' => 'GlassPane13Height'],
                'D2' => ['width' => 'GlassPane14Width', 'height' => 'GlassPane14Height'],
                'D3' => ['width' => 'GlassPane15Width', 'height' => 'GlassPane15Height'],
                'D4' => ['width' => 'GlassPane16Width', 'height' => 'GlassPane16Height'],
                // Add more mappings as needed
            ];

            // Check if the glass pane exists in the map
            if (isset($glassPaneMap[$glasspane])) {
                $GlassPaneWidth = $request->{$glassPaneMap[$glasspane]['width']};
                $GlassPaneHeight = $request->{$glassPaneMap[$glasspane]['height']};
            }else {
                $GlassPaneWidth = 0;
                $GlassPaneHeight = 0;
            }

            $LMData = ($GlassPaneWidth * $GlassPaneHeight) / 1000000;

            $description = sprintf('%s | %s | %s | %s | %s', $ScreenType, $glasspane, $glassType, $GlassPaneWidth, $GlassPaneHeight);

            $unitcost = ScreenGlassType::join('selected_screen_glass','screen_glass_type.id','selected_screen_glass.glass_id')
            ->where(['screen_glass_type.FireRating' => $FireRating,'screen_glass_type.GlassType' => $glassType,'screen_glass_type.status'=>1])
            ->wherein('selected_screen_glass.editBy', $userIds)
            ->select('selected_screen_glass.*')
            ->first();

            $unit_cost = (empty($unitcost))?0:$unitcost->glassSelectedPrice;

            $total_cost = $unit_cost * $LMData * $QTYOfScreenType;

            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Area M2',$unit_cost,$total_cost,'Glass');
        }
    }

    //side screen Glazing System
    if(!empty($request->GlazingSystem)){
        $TransomQuantity = $request->TransomQuantity + 1;
        $MullionQuantity = $request->MullionQuantity + 1;
        $GlazingSystem = $request->GlazingSystem;
        $ScreenType = $request->ScreenType;
        $alphabet = range('A', 'D'); // For row labels (A, B, C)
        $LMData = 0;
        for ($i = 0; $i < $TransomQuantity; $i++) {
            for ($j = 1; $j <= $MullionQuantity; $j++) {
                $glasspane = $alphabet[$i] . $j;
               // Map glass pane identifiers to their respective width and height properties
                $glassPaneMap = [
                    'A1' => ['width' => 'GlassPane1Width', 'height' => 'GlassPane1Height'],
                    'A2' => ['width' => 'GlassPane2Width', 'height' => 'GlassPane2Height'],
                    'A3' => ['width' => 'GlassPane3Width', 'height' => 'GlassPane3Height'],
                    'A4' => ['width' => 'GlassPane4Width', 'height' => 'GlassPane4Height'],
                    'B1' => ['width' => 'GlassPane5Width', 'height' => 'GlassPane5Height'],
                    'B2' => ['width' => 'GlassPane6Width', 'height' => 'GlassPane6Height'],
                    'B3' => ['width' => 'GlassPane7Width', 'height' => 'GlassPane7Height'],
                    'B4' => ['width' => 'GlassPane8Width', 'height' => 'GlassPane8Height'],
                    'C1' => ['width' => 'GlassPane9Width', 'height' => 'GlassPane9Height'],
                    'C2' => ['width' => 'GlassPane10Width', 'height' => 'GlassPane10Height'],
                    'C3' => ['width' => 'GlassPane11Width', 'height' => 'GlassPane11Height'],
                    'C4' => ['width' => 'GlassPane12Width', 'height' => 'GlassPane12Height'],
                    'D1' => ['width' => 'GlassPane13Width', 'height' => 'GlassPane13Height'],
                    'D2' => ['width' => 'GlassPane14Width', 'height' => 'GlassPane14Height'],
                    'D3' => ['width' => 'GlassPane15Width', 'height' => 'GlassPane15Height'],
                    'D4' => ['width' => 'GlassPane16Width', 'height' => 'GlassPane16Height'],
                    // Add more mappings as needed
                ];

                // Check if the glass pane exists in the map
                if (isset($glassPaneMap[$glasspane])) {
                    $GlassPaneWidth = $request->{$glassPaneMap[$glasspane]['width']};
                    $GlassPaneHeight = $request->{$glassPaneMap[$glasspane]['height']};
                }else {
                    $GlassPaneWidth = 0;
                    $GlassPaneHeight = 0;
                }

                $LMData += ($GlassPaneWidth * 4) + ($GlassPaneHeight * 4);
            }
        }

        $LMData /= 1000;

        $GlazingBead = $request->GlazingBeadHeight .' x '. $request->GlazingBeadWidth;

        $description = sprintf('%s | %s | %s', $ScreenType, $GlazingSystem, $GlazingBead);

        $unitcost = ScreenGlazingType::join('selected_screen_glazing','screen_glazing_type.id','selected_screen_glazing.glazing_id')
        ->where(['screen_glazing_type.FireRating' => $FireRating,'screen_glazing_type.GlazingSystem' => $GlazingSystem,'screen_glazing_type.status'=>1])
        ->wherein('selected_screen_glazing.editBy', $userIds)
        ->select('selected_screen_glazing.*','screen_glazing_type.*')
        ->first();

        $unit_cost = (empty($unitcost))?0:$unitcost->glazingSelectedPrice;

        $total_cost = $unit_cost * $LMData * $QTYOfScreenType;

        saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Metre',$unit_cost,$total_cost,'GlazingSystem');
    }


    //GeneralLabourCost
    $BOMSetting = BOMSetting::select('*')->wherein('UserId', $userIds)->first();

    $GeneralLabourCost = BomGeneralLabourCost::with(['genLaborCost','genLaborCost.laborBomSettings'])->select('general_labour_cost.*','selected_generallabourcost.*','selected_generallabourcost.id as generalId','general_labour_cost.id')->join('selected_generallabourcost','selected_generallabourcost.generalLabourCostId','=','general_labour_cost.id')->wherein('general_labour_cost.UserId',$userIds)->orderBy('general_labour_cost.id','desc')->first();
    $LMData = 1;

    if(!empty($GeneralLabourCost)){
        if($GeneralLabourCost->MachiningOfScreenframe == 1){
            $data = getMyLaborCost('MachiningOfScreenframe', $GeneralLabourCost->genLaborCost);
            $description = "SS - Machining of Screen frame |".($GeneralLabourCost->MachiningOfScreenframeManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->MachiningOfScreenframeMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->MachiningOfScreenframeManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->MachiningOfScreenframeMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->MachiningOfGlazingBead == 1){
            $data = getMyLaborCost('MachiningOfGlazingBead', $GeneralLabourCost->genLaborCost);
            $description = "SS - Machining of Glazing Bead |".($GeneralLabourCost->MachiningOfGlazingBeadManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->MachiningOfGlazingBeadMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->MachiningOfGlazingBeadManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->MachiningOfGlazingBeadMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if (!empty($request->TransomQuantity) && $request->TransomQuantity != 0 && $GeneralLabourCost->MachiningOfTransom == 1) {
            $data = getMyLaborCost('MachiningOfTransom', $GeneralLabourCost->genLaborCost);
            $description = "SS - Machining of Transom |".($GeneralLabourCost->MachiningOfTransomManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->MachiningOfTransomMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->MachiningOfTransomManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->MachiningOfTransomMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if (!empty($request->SubFrameMaterial) && !empty($request->SubFrameBottomThickness) && $GeneralLabourCost->MachiningOfSubFrame == 1) {
            $data = getMyLaborCost('MachiningOfSubFrame', $GeneralLabourCost->genLaborCost);
            $description = "SS - Machining of Sub Frame |".($GeneralLabourCost->MachiningOfSubFrameManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->MachiningOfSubFrameMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->MachiningOfSubFrameManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->MachiningOfSubFrameMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->CuttingOfScreenframe == 1){
            $data = getMyLaborCost('CuttingOfScreenframe', $GeneralLabourCost->genLaborCost);
            $description = "SS - Cutting Of Screen frame |".($GeneralLabourCost->CuttingOfScreenframeManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->CuttingOfScreenframeMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->CuttingOfScreenframeManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->CuttingOfScreenframeMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->CuttingOfGlazingBead == 1){
            $data = getMyLaborCost('CuttingOfGlazingBead', $GeneralLabourCost->genLaborCost);
            $description = "SS - Cutting Of Glazing Bead |".($GeneralLabourCost->CuttingOfGlazingBeadManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->CuttingOfGlazingBeadMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->CuttingOfGlazingBeadManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->CuttingOfGlazingBeadMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if (!empty($request->TransomQuantity) && $request->TransomQuantity != 0 && $GeneralLabourCost->CuttingOfTransom == 1) {
            $data = getMyLaborCost('CuttingOfTransom', $GeneralLabourCost->genLaborCost);
            $description = "SS - Cutting Of Transom |".($GeneralLabourCost->CuttingOfTransomManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->CuttingOfTransomMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->CuttingOfTransomManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->CuttingOfTransomMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if (!empty($request->SubFrameMaterial) && !empty($request->SubFrameBottomThickness) && $GeneralLabourCost->CuttingOfSubFrame == 1) {
            $data = getMyLaborCost('CuttingOfSubFrame', $GeneralLabourCost->genLaborCost);
            $description = "SS - Cutting Of Sub Frame |".($GeneralLabourCost->CuttingOfSubFrameManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->CuttingOfSubFrameMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->CuttingOfSubFrameManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->CuttingOfSubFrameMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->ScreenAssembley == 1){
            $data = getMyLaborCost('ScreenAssembley', $GeneralLabourCost->genLaborCost);
            $description = "SS - Screen Assembley |".($GeneralLabourCost->ScreenAssembleyManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->ScreenAssembleyMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->ScreenAssembleyManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->ScreenAssembleyMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if (!empty($request->TransomQuantity) && $request->TransomQuantity != 0 && $GeneralLabourCost->TransomAssembley == 1) {
            $data = getMyLaborCost('TransomAssembley', $GeneralLabourCost->genLaborCost);
            $description = "SS - Transom Assembley |".($GeneralLabourCost->TransomAssembleyManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->TransomAssembleyMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->TransomAssembleyManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->TransomAssembleyMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if (!empty($request->SubFrameMaterial) && !empty($request->SubFrameBottomThickness) && $GeneralLabourCost->SubFrameAssembley == 1) {
            $data = getMyLaborCost('SubFrameAssembley', $GeneralLabourCost->genLaborCost);
            $description = "SS - Sub Frame Assembley |".($GeneralLabourCost->SubFrameAssembleyManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->SubFrameAssembleyMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->SubFrameAssembleyManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->SubFrameAssembleyMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->FittingOfGlass == 1){
            $data = getMyLaborCost('FittingOfGlass', $GeneralLabourCost->genLaborCost);
            $description = "SS -Fitting Of Glass |".($GeneralLabourCost->FittingOfGlassManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->FittingOfGlassMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->FittingOfGlassManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->FittingOfGlassMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->FittingOfGlazingSystem == 1){
            $data = getMyLaborCost('FittingOfGlazingSystem', $GeneralLabourCost->genLaborCost);
            $description = "SS - Fitting Of Glazing System |".($GeneralLabourCost->FittingOfGlazingSystemManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->FittingOfGlazingSystemMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->FittingOfGlazingSystemManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->FittingOfGlazingSystemMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->FittingOfGlazingBead == 1){
            $data = getMyLaborCost('FittingOfGlazingBead', $GeneralLabourCost->genLaborCost);
            $description = "SS - Fitting Of Glazing Bead |".($GeneralLabourCost->FittingOfGlazingBeadManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->FittingOfGlazingBeadMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->FittingOfGlazingBeadManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->FittingOfGlazingBeadMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        // if($GeneralLabourCost->SprayFinishOf == 1){
        //     $data = getMyLaborCost('SprayFinishOf', $GeneralLabourCost->genLaborCost);
        //     $description = "SS - Spray Finish Of |".($GeneralLabourCost->SprayFinishOfManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->SprayFinishOfMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
        //     $unit_cost = ($GeneralLabourCost->SprayFinishOfManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->SprayFinishOfMachineMinutes * ($data->labour_cost_per_machine/ 60));
        //     $total_cost = $unit_cost * $QTYOfScreenType;
        //     saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        // }

        if($GeneralLabourCost->SprayFinishOfScreenframe == 1){
            $data = getMyLaborCost('SprayFinishOfScreenframe', $GeneralLabourCost->genLaborCost);
            $description = "SS - Spray Finish Of Screen frame |".($GeneralLabourCost->SprayFinishOfScreenframeManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->SprayFinishOfScreenframeMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->SprayFinishOfScreenframeManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->SprayFinishOfScreenframeMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->SprayFinishGlazingBead == 1){
            $data = getMyLaborCost('SprayFinishGlazingBead', $GeneralLabourCost->genLaborCost);
            $description = "SS - Spray Finish Glazing Bead |".($GeneralLabourCost->SprayFinishGlazingBeadManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->SprayFinishGlazingBeadMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->SprayFinishGlazingBeadManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->SprayFinishGlazingBeadMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if (!empty($request->TransomQuantity) && $request->TransomQuantity != 0 && $GeneralLabourCost->SprayFinishOfTransom == 1) {
            $data = getMyLaborCost('SprayFinishOfTransom', $GeneralLabourCost->genLaborCost);
            $description = "SS - Spray Finish Of Transom |".($GeneralLabourCost->SprayFinishOfTransomManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->SprayFinishOfTransomMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->SprayFinishOfTransomManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->SprayFinishOfTransomMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if (!empty($request->SubFrameMaterial) && !empty($request->SubFrameBottomThickness) && $GeneralLabourCost->SprayFinishOfSubFrame == 1) {
            $data = getMyLaborCost('SprayFinishOfSubFrame', $GeneralLabourCost->genLaborCost);
            $description = "SS - Spray Finish Of Sub Frame |".($GeneralLabourCost->SprayFinishOfSubFrameManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->SprayFinishOfSubFrameMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->SprayFinishOfSubFrameManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->SprayFinishOfSubFrameMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->PallettingPackaging == 1){
            $data = getMyLaborCost('PallettingPackaging', $GeneralLabourCost->genLaborCost);
            $description = "SS - Palletting Packaging |".($GeneralLabourCost->PallettingPackagingManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->PallettingPackagingMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->PallettingPackagingManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->PallettingPackagingMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

        if($GeneralLabourCost->LoadingOfLorry == 1){
            $data = getMyLaborCost('LoadingOfLorry', $GeneralLabourCost->genLaborCost);
            $description = "SS - Loading Of Lorry |".($GeneralLabourCost->LoadingOfLorryManMinutes/ 60)."|".$data->labour_cost_per_man."|".($GeneralLabourCost->LoadingOfLorryMachineMinutes / 60) ."|".$data->labour_cost_per_machine;
            $unit_cost = ($GeneralLabourCost->LoadingOfLorryManMinutes * ($data->labour_cost_per_man/ 60)) + ($GeneralLabourCost->LoadingOfLorryMachineMinutes * ($data->labour_cost_per_machine/ 60));
            $total_cost = $unit_cost * $QTYOfScreenType;
            saveScreenBOMCalculation($userLoginId, $request,$description,$LMData,$QTYOfScreenType,'Each',$unit_cost,$total_cost,'GeneralLabourCosts');
        }

    }
}

function discountQuotationValue($quotationId,$versionId){
    $QuotationVersion = QuotationVersion::where(['quotation_id'=> $quotationId,'id'=> $versionId])->value('discountQuotation');
    return $QuotationVersion;
}

function discountQuote($quotationId,$versionId): bool{
    $Items = Item::where(['items.QuotationId' => $quotationId, 'items.VersionId' => $versionId])->get();

    $quotation = Quotation::where('id',$quotationId)->first();

    if(!empty($Items)){
        foreach($Items as $data){
            $itemid = $data->itemId;

            $IronmongaryPrice = 0;
            if(!empty($data->IronmongeryID)){
                $AI = AddIronmongery::select('discountprice')->where('id',$data->IronmongeryID)->first();
                $userIds = CompanyUsers();
                $margin = BOMSetting::wherein('UserId',$userIds)->value('margin_for_material');
                $marginDiscount = discountQuotationValue($data->QuotationId,$data->VersionId);
                if($marginDiscount != 0){
                    $margin += $marginDiscount;
                }

                $marginwithcal = 100 - $margin;
                $testvar = $marginwithcal/100;
                $totalcost = $AI->discountprice / $testvar;
                $IronmongaryPrice = round(($totalcost),2);
            }

            BOMUpdate($data, $data->configurableitems);

            $BOMCalculation = BOMCalculation::select('*')->where('QuotationId',$quotationId)->where('DoorType',$data->DoorType)->where('itemId',$itemid)->get();
            $GTSellPrice = 0;
            $GTSellPriceTotal = 0;
            if(!empty($BOMCalculation)){
                foreach($BOMCalculation as $value){
                    if($value->Category != 'Ironmongery&MachiningCosts'){
                        $GTSellPrice += $value->GTSellPrice;
                    }
                }

                $ItemMaster = ItemMaster::where('itemID',$itemid)->get()->count();
                $GTSellPriceTotal = ($ItemMaster > 0) ? round(($GTSellPrice/$ItemMaster),2) : $GTSellPrice;
            }

            Item::where('itemId', $itemid)->update([
                'DoorsetPrice' => $GTSellPriceTotal,
                'IronmongaryPrice' => $IronmongaryPrice,
            ]);
        }
    }

    $NonConfigurableItemStore = NonConfigurableItemStore::where(['non_configurable_item_store.quotationId' => $quotationId, 'non_configurable_item_store.versionId' => $versionId])->get();
    $margin = discountQuotationValue($quotationId,$versionId);
    $currencyPrice = getCurrencyRate($quotationId);
    if(!empty($NonConfigurableItemStore)){
        foreach($NonConfigurableItemStore as $val){
            $NonConfigurableItems = NonConfigurableItems::where('id',$val->nonConfigurableId)->first();
            $originalPrice = $NonConfigurableItems->price;

            $price = $originalPrice * (1 + ($margin / 100));

            $price = ($price >= 0)
                ? floor($price * 100) / 100
                : ceil($price * 100) / 100;
            NonConfigurableItemStore::where('id', $val->id)->update([
                // 'price' => $price,
                // 'total_price' => $price,
                'price' => $price * $currencyPrice,
                'total_price' => $price * $val->quantity * $currencyPrice,
            ]);
        }
    }

    $SideScreenItems = SideScreenItem::where(['side_screen_items.QuotationId' => $quotationId, 'side_screen_items.VersionId' => $versionId])->get();
    if(!empty($SideScreenItems)){
        foreach($SideScreenItems as $data){
            $id = $data->id;
            sideScreenBOM($data);

            $ScreenBOMCalculation = ScreenBOMCalculation::select('*')->where('QuotationId',$quotationId)->where('ScreenType',$data->ScreenType)->where('ScreenId',$id)->get();
            $GTSellPrice = 0;
            $GTSellPriceTotal = 0;
            if(!empty($ScreenBOMCalculation)){
                foreach($ScreenBOMCalculation as $value){
                    $GTSellPrice += $value->GTSellPrice;
                }

                $ItemMaster = SideScreenItemMaster::where('ScreenId',$id)->get()->count();
                $GTSellPriceTotal = ($ItemMaster > 0) ? round(($GTSellPrice/$ItemMaster),2) : $GTSellPrice;
            }

            SideScreenItem::where('id', $id)->update([
                'ScreenPrice' => $GTSellPriceTotal
            ]);
        }
    }

    return true;
}

function doorPlug1_2($FireRating,$IronmongerySet,$Leaf1VisionPanel,$id,$isBorder=false,$IntumescentNotSupplied=null){
    $outerColor = '';
    $innerColor = '';

    $outerColor2 = '';
    $innerColor2 = '';

    $greenColor = '#2ecc71'; //green - intumescent fitted
    $redColor   = '#e74c3c'; //red   - intumescent NOT fitted
    $silverColor = '#bdc3c7'; //silver - ironmongery

    if(($FireRating == 'FD30' || $FireRating == 'FD30s') && $IronmongerySet == 'No' && $Leaf1VisionPanel == 'Yes'){
        $outerColor = '#f4d23c'; //yellow
        $innerColor = '#2ecc71'; //green

        $outerColor2 = '#f4d23c'; //yellow
        $innerColor2 = '#f39c12'; //orange
    }

    if(($FireRating == 'FD30' || $FireRating == 'FD30s') && $IronmongerySet == 'Yes' && $Leaf1VisionPanel == 'Yes'){
        $outerColor = '#f4d23c'; //yellow
        $innerColor = '#bdc3c7'; //silver

        $outerColor2 = '#f4d23c'; //yellow
        $innerColor2 = '#f39c12'; //orange
    }

    if(($FireRating == 'FD30' || $FireRating == 'FD30s') && $IronmongerySet == 'Yes' && $Leaf1VisionPanel == 'No'){
        $outerColor = '#f4d23c'; //yellow
        $innerColor = '#bdc3c7'; //silver
    }

    if(($FireRating == 'FD30' || $FireRating == 'FD30s') && $IronmongerySet == 'No' && $Leaf1VisionPanel == 'No'){
        $outerColor = '#f4d23c'; //yellow
        $innerColor = '#2ecc71'; //green

    }

    if(($FireRating == 'FD60' || $FireRating == 'FD60s') && $IronmongerySet == 'No' && $Leaf1VisionPanel == 'Yes'){
        $outerColor = '#1f3a93'; //Blue
        $innerColor = '#2ecc71'; //green

        $outerColor2 = '#1f3a93'; //Blue
        $innerColor2 = '#f39c12'; //orange
    }

    if(($FireRating == 'FD60' || $FireRating == 'FD60s') && $IronmongerySet == 'Yes' && $Leaf1VisionPanel == 'Yes'){
        $outerColor = '#1f3a93'; //Blue
        $innerColor = '#bdc3c7'; //silver

        $outerColor2 = '#1f3a93'; //Blue
        $innerColor2 = '#f39c12'; //orange
    }

    if(($FireRating == 'FD60' || $FireRating == 'FD60s') && $IronmongerySet == 'Yes' && $Leaf1VisionPanel == 'No'){
        $outerColor = '#1f3a93'; //Blue
        $innerColor = '#bdc3c7'; //silver
    }

    if(($FireRating == 'FD60' || $FireRating == 'FD60s') && $IronmongerySet == 'No' && $Leaf1VisionPanel == 'No'){
        $outerColor = '#1f3a93'; //Blue
        $innerColor = '#2ecc71'; //green
    }

    /**
     * NEW UPDATE: When a silver tree is used the orange tree does not need to
     * pull through. So if plug 1 is silver (ironmongery) we suppress plug 2
     * (orange) and only show the silver tree (background colour unchanged).
     */
    if($innerColor == $silverColor && $Leaf1VisionPanel == 'No'){
        $outerColor2 = '';
        $innerColor2 = '';
    }

    /**
     * NEW UPDATE: "Intumescent Not Supplied" (door only / no frame, box ticked).
     * The green tree turns red (Red = Intumescent not Fitted). The background
     * (yellow for FD30, blue for FD60) stays the same.
     */
    if(!empty($IntumescentNotSupplied) && $IntumescentNotSupplied == 1){
        // Red = Intumescent not Fitted. This status takes priority on plug 1,
        // even when the door has ironmongery (silver) - the client wants the
        // red tree to show whenever intumescent is not supplied.
        if($innerColor == $greenColor || $innerColor == $silverColor){
            $innerColor = $redColor;
        }
        if($innerColor2 == $greenColor){
            $innerColor2 = $redColor;
        }
    }

    $Tbl = '';
    $settings = SettingCurrency::where('UserId', $id)
        ->select('HideCosts', 'companyCode', 'doorPlugActivated')
        ->first();

    $companyCode = $settings->companyCode ?? null;
    $doorPlugActivated = $settings->doorPlugActivated;

    if($doorPlugActivated == 1){

        if (!empty($outerColor) && !empty($innerColor) && $FireRating !== 'NFR') {
            $Tbl .= '<td style="border:1px solid #000; padding:5px; text-align:center; width:80px;">
                <div style="width: 90px;
                            height: 90px;
                            margin: auto;
                            position: relative;
                            top: 14px;">

                    <!-- Outer Circle -->
                    <div style="
                            width: 70px;
                            height: 70px;
                            background: ' . $outerColor . ';
                            border-radius: 50%;
                            position: absolute;
                            top: -6px;
                    "></div>

                    <!-- Triangle -->
                    <div style="
                            width: 0;
                            height: 0;
                            border-left: 30px solid transparent;
                            border-right: 30px solid transparent;
                            border-bottom: 36px solid ' . $innerColor . ';
                            position: absolute;
                            top: 4px;
                            left: 7px;
                    "></div>

                    <!-- Trunk -->
                    <div style="
                        width: 10px;
                        height: 16px;
                        background: ' . $innerColor . ';
                        position: absolute;
                        top: 37px;
                        left: 32px;
                    "></div>

                    <!-- Number -->
                    <div style="
                    position: absolute;
                    left: -8px;
                    top: 26px;
                    width: 100%;
                    text-align: center;
                    color: #fff;
                    font-size: 10px;
                    font-weight: bold;
                    ">
                        ' . htmlspecialchars($companyCode) . '
                    </div>

                </div>

            </td>';
        }else{
            if($isBorder == true){
                $Tbl .= '<td style="border: 1px solid black; padding: 5px;"></td>';
            }
        }


        if (!empty($outerColor2) && !empty($innerColor2) && $FireRating !== 'NFR') {
            $Tbl .= '<td style="border:1px solid #000; padding:5px; text-align:center; width:80px;">
                <div style="width: 90px;
                            height: 90px;
                            margin: auto;
                            position: relative;
                            top: 14px;">

                    <!-- Outer Circle -->
                    <div style="
                            width: 70px;
                            height: 70px;
                            background: ' . $outerColor2 . ';
                            border-radius: 50%;
                            position: absolute;
                            top: -6px;
                    "></div>

                    <!-- Triangle -->
                    <div style="
                            width: 0;
                            height: 0;
                            border-left: 30px solid transparent;
                            border-right: 30px solid transparent;
                            border-bottom: 36px solid ' . $innerColor2 . ';
                            position: absolute;
                            top: 4px;
                            left: 7px;
                    "></div>

                    <!-- Trunk -->
                    <div style="
                        width: 10px;
                        height: 16px;
                        background: ' . $innerColor2 . ';
                        position: absolute;
                        top: 37px;
                        left: 32px;
                    "></div>

                    <!-- Number -->
                    <div style="
                    position: absolute;
                    left: -8px;
                    top: 26px;
                    width: 100%;
                    text-align: center;
                    color: #fff;
                    font-size: 10px;
                    font-weight: bold;
                    ">
                        ' . htmlspecialchars($companyCode) . '
                    </div>

                </div>

            </td>';
        }else{
            if($isBorder == true){
                $Tbl .= '<td style="border: 1px solid black; padding: 5px;"></td>';
            }
        }
    }

    return $Tbl;
}

// Client rule (2026-09-02 for the Excel export, extended to the BOM PDF 2026-10-08): a Door Details
// row's Unit Cost / Total Cost / Unit Price Sell / GT Sell Price is whatever the stored Breakdown
// adds up to (core + facing + lipping + finish + overpanel), with the row's own margin applied on
// top — NOT the figure LeafSetBesPoke() saved, which omits the overpanel share. This is a display
// override only: nothing here writes back to bom_calculations. Shared by DoorTypeSheet (Excel) and
// DoorSchedule/BOM/LeafSetBespoke.blade.php (PDF/HTML) so the two can't drift apart again.

// Pull the per-leaf array out of a bom_calculations.Breakdown value, which may arrive as the raw
// JSON string from the row or as an already-decoded array.
function leafSetBespokeBreakdownLeaves($breakdown): array {
    if (is_array($breakdown)) {
        return $breakdown['leaves'] ?? $breakdown;
    }

    $decoded = json_decode((string) $breakdown, true);

    return is_array($decoded) ? ($decoded['leaves'] ?? []) : [];
}

// Returns null when the row carries no usable breakdown, so callers fall back to the stored values.
function leafSetBespokeDisplayTotals(array $leaves, $quantity, $rawMargin): ?array {
    if (empty($leaves)) {
        return null;
    }

    // totalLeafCost is computed once, authoritatively, in buildLeafSetBreakdownEntry()
    // (common_helper.php). Re-deriving it from facingTotal/finishTotal here would double-count a
    // Laminate leaf that has both a generic facing rate and a matched sheet price.
    $unitCost = round(array_sum(array_map(static fn ($leaf) => (float) ($leaf['totalLeafCost'] ?? 0), $leaves)), 2);
    $qty = is_numeric($quantity) ? (float) $quantity : 1.0;
    $totalCost = round($unitCost * $qty, 2);

    $marginPercent = (float) rtrim(trim((string) $rawMargin), '%');
    if ($marginPercent < 0 || $marginPercent >= 100) {
        $marginPercent = 0.0;
    }

    $sell = static fn (float $cost): float => $marginPercent > 0
        ? round($cost / (1 - $marginPercent / 100), 2)
        : $cost;

    return [
        'unitCost' => $unitCost,
        'totalCost' => $totalCost,
        'unitPriceSell' => $sell($unitCost),
        'gtSellPrice' => $sell($totalCost),
    ];
}

// What a Door Details row should actually print: the breakdown figures when the row has a stored
// Breakdown, otherwise the values LeafSetBesPoke() saved. Always returns all four keys, so callers
// never have to repeat the fallback. Takes a bom_calculations row.
function leafSetBespokeRowTotals($row): array {
    $totals = leafSetBespokeDisplayTotals(
        leafSetBespokeBreakdownLeaves($row->Breakdown ?? null),
        $row->QuantityOfDoorTypes ?? 1,
        $row->Margin ?? 0
    );

    if ($totals !== null) {
        return $totals;
    }

    return [
        'unitCost' => $row->UnitCost,
        'totalCost' => round($row->UnitCost * $row->QuantityOfDoorTypes, 2),
        'unitPriceSell' => $row->UnitPriceSell,
        'gtSellPrice' => $row->GTSellPrice,
    ];
}
