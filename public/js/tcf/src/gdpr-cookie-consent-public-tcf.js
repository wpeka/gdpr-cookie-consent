/**
 * Frontend JavaScript.
 *
 * @package    Gdpr_Cookie_Consent
 * @subpackage Gdpr_Cookie_Consent/public
 * @author     wpeka <https://club.wpeka.com>
 */

import { CmpApi, CmpApiModel, CmpStatus } from "@iabtechlabtcf/cmpapi";
import { TCModel, TCString, GVL } from "@iabtechlabtcf/core";
import * as cmpstub from "@iabtechlabtcf/stub";

if (!(iabtcf.is_iabtcf_on === true || iabtcf.is_iabtcf_on === "true" || iabtcf.is_iabtcf_on === "1")) {
  // IAB TCF is disabled → do nothing
  
} else {

  //test cmp id and version
  const cmpId = 449;
  const cmpVersion = 1;
  cmpstub();

  // ID lists used by the "all" toggles, built from the downloaded vendor list
  // once it is ready (same rules the admin used when saving its copy).
  const iabIds = {
    allvendors: [],
    allVendorsWithPurposes: [],
    allLegintVendors: [],
    allPurposes: [],
    allLegintPurposes: [],
    allSpecialFeatures: [],
  };

  function buildIabIds() {
    const vendors = Object.values(gvl.vendors);
    iabIds.allvendors = vendors.map((v) => v.id);
    iabIds.allVendorsWithPurposes = vendors.filter((v) => v.purposes.length).map((v) => v.id);
    iabIds.allLegintVendors = vendors.filter((v) => v.legIntPurposes.length).map((v) => v.id);
    iabIds.allPurposes = Object.keys(gvl.purposes).map(Number);
    iabIds.allLegintPurposes = iabIds.allPurposes.filter(
      (id) => Object.keys(gvl.getVendorsWithLegIntPurpose(id)).length
    );
    iabIds.allSpecialFeatures = Object.keys(gvl.specialFeatures).map(Number);
  }

  function initDisclosedVendors() {
    iabIds.allvendors.forEach((id) => tcModel.vendorsDisclosed.set(id));
  }
  //functions to handle tc string cookie
  var GDPR_Cookie = {
    set: function (name, value, days) {
      if (days) {
        var date = new Date();
        date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
        var expires = "; expires=" + date.toUTCString();
      } else {
        var expires = "";
      }
      document.cookie =
        name + "=" + encodeURIComponent(value) + expires + "; path=/";
    },
    read: function (name) {
      var nameEQ = name + "=";
      var ca = document.cookie.split(";");
      var ca_length = ca.length;
      for (var i = 0; i < ca_length; i++) {
        var c = ca[i];
        while (c.charAt(0) == " ") {
          c = c.substring(1, c.length);
        }
        if (c.indexOf(nameEQ) === 0) {
          return decodeURIComponent(c.substring(nameEQ.length, c.length));
        }
      }
      return null;
    },
    exists: function (name) {
      return this.read(name) !== null;
    },
    getallcookies: function () {
      var pairs = document.cookie.split(";");
      var cookieslist = {};
      var pairs_length = pairs.length;
      for (var i = 0; i < pairs_length; i++) {
        var pair = pairs[i].split("=");
        cookieslist[(pair[0] + "").trim()] = unescape(pair[1]);
      }
      return cookieslist;
    },
    erase: function (name) {
      this.set(name, "", -10);
    },
  };

  //url of the location where vendor-list.json is hosted
  GVL.baseUrl = "https://appwplegalpages.b-cdn.net/";

  const gvl = new GVL();

  // Share the vendor list this bundle already downloads, so public.js can
  // render the vendor rows from it instead of the page inlining a copy.
  // Same shape the settings modal used before: arrays ordered by ID.
  const vendorListPromise = gvl.readyPromise.then(() => ({
    vendors: Object.values(gvl.vendors),
    purposes: Object.values(gvl.purposes),
    specialPurposes: Object.values(gvl.specialPurposes),
    features: Object.values(gvl.features),
    dataCategories: Object.values(gvl.dataCategories || {}),
  }));
  vendorListPromise.catch(() => {}); // failure is logged below; don't add an unhandled rejection
  window.wplIabVendorList = vendorListPromise;
  // public.js (async) may run before this bundle; tell it the list exists.
  window.dispatchEvent(new CustomEvent("wplIabVendorListReady"));

  //tcf api definition provided by iab to handle and read the tcstring by vendors and validator

  //object to store consent provided by user
  let user_iab_consent = {};
  let user_gacm_consent = [];
  user_iab_consent.purpose_consent = [];
  user_iab_consent.purpose_legint = [];
  user_iab_consent.legint = [];
  user_iab_consent.consent = [];
  user_iab_consent.feature_consent = [];

  //tcModel that is encoded to form the tcString
  const tcModel = new TCModel();
  var encodedString = "default tc string...";
  var acString = "";
  const eventListeners = [];
  var is_gacm_on = iabtcf.is_gacm_on == true || iabtcf.is_gacm_on == "true" || iabtcf.is_gacm_on == "1" ? 'true' : 'false' ;
  var is_gcm_advertiser_mode = iabtcf.is_gcm_advertiser_mode == true || iabtcf.is_gcm_advertiser_mode == "true"  || iabtcf.is_gcm_advertiser_mode == "1" ? 'true' : 'false';
  //initializaation of cmp api instance that is used to read tcString by vendors and validator
  let cmpApi;
  let reportedUiVisible = null;

  const CONSENT_UI_SELECTORS = [
    "#gdpr-cookie-consent-bar",
    "#gdpr-popup",
    "#gdpr-gdprmodal",
  ];

  function isConsentUiVisible() {
    return CONSENT_UI_SELECTORS.some((selector) => {
      const el = document.querySelector(selector);
      return !!(el && el.getClientRects().length && getComputedStyle(el).visibility !== "hidden");
    });
  }

  function currentTCString() {
    return GDPR_Cookie.exists("wpl_tc_string") ? GDPR_Cookie.read("wpl_tc_string") : "";
  }

  function reportToCmpApi(tcString, uiVisible) {
    if (!cmpApi) {
      return;
    }
    cmpApi.update(tcString, uiVisible);
    reportedUiVisible = uiVisible;
    if (CmpApiModel.tcModel && !CmpApiModel.tcModel.vendorListVersion && gvl.vendorListVersion) {
      CmpApiModel.tcModel.vendorListVersion = gvl.vendorListVersion;
    }
  }

  function syncUiVisibility() {
    if (!cmpApi) {
      return;
    }
    const visible = isConsentUiVisible();
    if (visible === reportedUiVisible) {
      return;
    }
    if (!visible && reportedUiVisible === null) {
      CmpApiModel.cmpStatus = CmpStatus.LOADED;
      return;
    }
    reportToCmpApi(currentTCString(), visible);
  }

  function watchConsentUi() {
    let pending = false;
    const schedule = () => {
      if (pending) {
        return;
      }
      pending = true;

      setTimeout(() => {
        pending = false;
        syncUiVisibility();
      }, 50);
    };
    const observer = new MutationObserver(schedule);
    const observed = new Set();
    const observeUi = () => {
      CONSENT_UI_SELECTORS.forEach((selector) => {
        const el = document.querySelector(selector);
        if (el && !observed.has(el)) {
          observed.add(el);
          observer.observe(el, { attributes: true, attributeFilter: ["style", "class"] });
        }
      });
    };
    observeUi();

    new MutationObserver(() => {
      observeUi();
      schedule();
    }).observe(document.body, { childList: true });
    syncUiVisibility();
  }

  // Load the consent held in a TC string into user_iab_consent, the state the
  // toggles are synced from (including vendors rendered later on scroll).
  function setUserConsentFromTCString(tcString) {
    const decoded_consent = TCString.decode(tcString);
    user_iab_consent.purpose_consent = Array.from(
      decoded_consent.purposeConsents.set_
    );
    user_iab_consent.purpose_legint = Array.from(
      decoded_consent.purposeLegitimateInterests.set_
    );
    user_iab_consent.legint = Array.from(
      decoded_consent.vendorLegitimateInterests.set_
    );
    user_iab_consent.consent = Array.from(decoded_consent.vendorConsents.set_);
    user_iab_consent.feature_consent = Array.from(
      decoded_consent.specialFeatureOptins.set_
    );
  }

  // Every Google Ad Tech Provider ID listed for the site (rows without an ID,
  // such as a trailing blank row, are skipped).
  function allGacmVendorIds() {
    return (iabtcf.gacm_data || [])
      .map((vendor) => Number(vendor && vendor[0]))
      .filter((id) => id > 0);
  }

  //if tc string cookie for consent by user exists, read it, decode it and strore in the object
  if (GDPR_Cookie.exists("wpl_tc_string")) {
    setUserConsentFromTCString(GDPR_Cookie.read("wpl_tc_string"));
  }
  if (GDPR_Cookie.exists("IABTCF_AddtlConsent")) {
    const [specVersion, consentedPart, disclosedPart] = GDPR_Cookie.read(
      "IABTCF_AddtlConsent"
    ).split("~");

    const consentedIds = consentedPart.split(".").map(Number);

    user_gacm_consent = consentedIds;
    if (user_gacm_consent.length == 1 && Number(user_gacm_consent[0]) == 0)
      user_gacm_consent = [];
  }
  window.syncVendorToggles = function () {
    jQuery(".vendor-switch-handler.consent-switch").each(function () {
      // Get the value of the current element
      const value = jQuery(this).val();

      // Check if the value is in the user_iab_consent.consent array
      if (user_iab_consent.consent.includes(Number(value))) { 
        jQuery(this).prop("checked", true); // Mark as checked
      } else {
        jQuery(this).prop("checked", false); // Ensure it is unchecked
      }
    });
    jQuery(".vendor-switch-handler.legint-switch").each(function () {
      const value = jQuery(this).val();

      if (user_iab_consent.legint.includes(Number(value))) {
        jQuery(this).prop("checked", true);
      } else {
        jQuery(this).prop("checked", false);
      }
    });
  }

  jQuery(document).on("wplp_vendors_rendered", function () {
    if (typeof window.syncVendorToggles === "function") {
      window.syncVendorToggles();
    }
  });

  //function to set switches of selected consents to on
  (function ($) {
    // Select all input elements using the class
    window.syncVendorToggles();
    $(".purposes-switch-handler.consent-switch").each(function () {
      const value = $(this).val();

      if (user_iab_consent.purpose_consent.includes(Number(value))) {
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
      }
    });
    $(".purposes-switch-handler.legint-switch").each(function () {
      const value = $(this).val();

      if (user_iab_consent.purpose_legint.includes(Number(value))) {
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
      }
    });
    $(".special-features-switch-handler.consent-switch").each(function () {
      const value = $(this).val();

      if (user_iab_consent.feature_consent.includes(Number(value))) {
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
      }
    });
    $(".gacm-vendor-switch-handler.consent-switch").each(function () {
      // Get the value of the current element
      const value = $(this).val();

      // Check if the value is in the user_iab_consent.consent array
      if (user_gacm_consent.includes(Number(value))) {
        $(this).prop("checked", true); // Mark as checked
      } else {
        $(this).prop("checked", false); // Ensure it is unchecked
      }
    });

    $(".gacm-vendor-all-switch-handler").each(function () {
      let flag = true;
      for (let i = 0; i < iabtcf.gacm_data.length - 1; i++) {
        const feature = iabtcf.gacm_data[i][0];
        if (!user_gacm_consent.includes(Number(feature))) {
          flag = false;
          break;
        }
      }
      if (flag) $(this).prop("checked", true);
      else $(this).prop("checked", false);
    });
  })(jQuery);

  // The "all" switches act on the ID lists from buildIabIds(), which are empty
  // until the vendor list has loaded: switching one on before then would
  // consent to nothing. Keep them disabled until the lists are built. If the
  // list never loads they stay disabled; no TC string can be built then anyway.
  const ID_LIST_ALL_SWITCHES =
    ".vendor-all-switch-handler, .purposes-all-switch-handler, .special-features-all-switch-handler";
  jQuery(ID_LIST_ALL_SWITCHES).prop("disabled", true);

  // Set the "all" switches from the saved consent. Needs the ID lists, so it
  // runs once the vendor list has loaded.
  function syncAllSwitches() {
    const $ = jQuery;
    const allIn = (ids, consented) => ids.every((id) => consented.includes(id));

    // Vendors without consent purposes can't be consented to, so they don't count.
    $(".vendor-all-switch-handler").prop(
      "checked",
      allIn(iabIds.allVendorsWithPurposes, user_iab_consent.consent) &&
        allIn(iabIds.allLegintVendors, user_iab_consent.legint)
    );
    $(".purposes-all-switch-handler").prop(
      "checked",
      allIn(iabIds.allPurposes, user_iab_consent.purpose_consent) &&
        allIn(iabIds.allLegintPurposes, user_iab_consent.purpose_legint)
    );
    $(".special-features-all-switch-handler").prop(
      "checked",
      allIn(iabIds.allSpecialFeatures, user_iab_consent.feature_consent)
    );
  }

  //function to setup gvl once it has returned the promise and resolved it
  gvl.readyPromise.then(() => {
    buildIabIds();
    syncAllSwitches();
    jQuery(ID_LIST_ALL_SWITCHES).prop("disabled", false);
    try {
      tcModel.gvl = gvl;
      tcModel.tcfPolicyVersion = gvl.tcfPolicyVersion;
      tcModel.publisherCountryCode = "IN";
      tcModel.version = 2;
      tcModel.cmpId = cmpId;
      tcModel.cmpVersion = cmpVersion;
      tcModel.gdprApplies = true;
      tcModel.isServiceSpecific = false;

      initDisclosedVendors();

      //initializing the cmp api
      if (tcModel && tcModel.gvl) {
        cmpApi = new CmpApi(cmpId, cmpVersion, false, {
          getTCData: (next, tcData, status) => {
            /*
            * If using with 'removeEventListener' command, add a check to see if tcData is not a boolean. */
            if (typeof tcData !== "boolean") {
              // tcData will be constructed via the TC string and can be added to here
              if(is_gacm_on == 'true') tcData.addtlConsent = acString;
              if(is_gcm_advertiser_mode == 'true') tcData.enableAdvertiserConsentMode = true;
            }
            // pass data and status along
            next(tcData, status);
          },
        });
      } else {
        console.error("GVL or TCModel is not ready");
      }
      if (GDPR_Cookie.exists("wpl_tc_string")) {
        updateTCModel();
      } else if (window.WPLConsent && window.WPLConsent.hasDecision("optin")) {
        // A decision recorded before this bundle loaded (GPC, Do Not Track, a
        // migrated consent) still needs its TC string.
        var decision = (window.WPLConsent.get() || {}).decision;
        if (decision == "accept_all") {
          selectAllUpdateTCModel();
        } else if (decision == "reject" || decision == "dismiss" || decision == "gpc" || decision == "dnt") {
          rejectTCModel();
        }
      }
      
      watchConsentUi();
    } catch (error) {
      console.error("Error during CMP initialization:", error);
    }
  }).catch(err => {
    console.error("GVL readyPromise failed:", err);
  });

  function updateTCModel() {
    try {
      if (user_iab_consent.consent) {
        tcModel.vendorConsents.forEach((value, vendorId) => {
          tcModel.vendorConsents.unset(vendorId);
        });
        tcModel.vendorConsents.set(user_iab_consent.consent.map(Number));
      }
      if (user_iab_consent.legint) {
        tcModel.vendorLegitimateInterests.forEach((value, vendorId) => {
          tcModel.vendorLegitimateInterests.unset(vendorId);
        });
        tcModel.vendorLegitimateInterests.set(
          user_iab_consent.legint.map(Number)
        );
      }
      if (user_iab_consent.purpose_consent) {
        tcModel.purposeConsents.forEach((value, purposeId) => {
          tcModel.purposeConsents.unset(purposeId);
        });
        tcModel.purposeConsents.set(user_iab_consent.purpose_consent.map(Number));
      }
      if (user_iab_consent.purpose_legint) {
        tcModel.purposeLegitimateInterests.forEach((value, purposeId) => {
          tcModel.purposeLegitimateInterests.unset(purposeId);
        });
        tcModel.purposeLegitimateInterests.set(
          user_iab_consent.purpose_legint.map(Number)
        );
      }
      if (user_iab_consent.feature_consent) {
        tcModel.specialFeatureOptins.forEach((value, featureId) => {
          tcModel.specialFeatureOptins.unset(featureId);
        });
        tcModel.specialFeatureOptins.set(
          user_iab_consent.feature_consent.map(Number)
        );
      }
      //creating ac string for google additional consent mode

      // Part 1: Specification version number
      var specVersion = "2";
      // Part 3: List of user-consented vendors (ATP IDs from user_gacm_consent array)
      var consentedIds = user_gacm_consent.join(".");
      // Part 5: List of disclosed vendors (from gacm_data that are NOT in user_gacm_consent)
      var disclosedVendors = iabtcf.gacm_data
        .map((vendor) => vendor[0]) // Extract only the 0th element (vendor ID)
        .filter((vendorId) => !user_gacm_consent.includes(Number(vendorId)));
      var disclosedIds = disclosedVendors.join(".");

      // Create the AC string
      acString = `${specVersion}~${consentedIds}~dv.${disclosedIds}`;
      tcModel.addtlConsent = acString;
      // Encode the updated tcModel
      encodedString = TCString.encode(tcModel);
      //setting the cookie
      GDPR_Cookie.set("wpl_tc_string", encodedString, 365);
      GDPR_Cookie.set("IABTCF_AddtlConsent", acString, 365);

      user_iab_consent.tcString = encodedString;
      tcModel.tcString = encodedString;
      tcModel.addtlConsent = acString;

      // Update the CMP state with the new TC string so that validator, vendors know about update and can read it
      reportToCmpApi(encodedString, false);
    } catch (error) {
      console.error("Error updating TCModel:", error);
    }
  }

  //function to update tcModel, generate tcString once user clicks on reject/decline button in consent banner
  function rejectTCModel() {
    try {
      tcModel.vendorConsents.forEach((value, vendorId) => {
        tcModel.vendorConsents.unset(vendorId);
      });

      tcModel.vendorLegitimateInterests.forEach((value, vendorId) => {
        tcModel.vendorLegitimateInterests.unset(vendorId);
      });

      tcModel.purposeConsents.forEach((value, purposeId) => {
        tcModel.purposeConsents.unset(purposeId);
      });

      tcModel.purposeLegitimateInterests.forEach((value, purposeId) => {
        tcModel.purposeLegitimateInterests.unset(purposeId);
      });

      tcModel.specialFeatureOptins.forEach((value, featureId) => {
        tcModel.specialFeatureOptins.unset(featureId);
      });

      //creating ac string for google additional consent mode

      var specVersion = "2";

      user_gacm_consent = [];

      // Part 5: List of disclosed vendors (from gacm_data that are NOT in user_gacm_consent)
      var disclosedVendors = iabtcf.gacm_data.map((vendor) => vendor[0]);
      var disclosedIds = disclosedVendors.join(".");

      // Create the AC string
      acString = `${specVersion}~~dv.${disclosedIds}`;
      tcModel.addtlConsent = acString;

      // Encode the updated tcModel
      encodedString = TCString.encode(tcModel);
      // Keep the in-memory consent in step with the string just written, so
      // vendors rendered later (on scroll) and later saves use this decision.
      setUserConsentFromTCString(encodedString);
      user_iab_consent.tcString = encodedString;
      tcModel.tcString = encodedString;
      GDPR_Cookie.set("wpl_tc_string", encodedString, 365);
      GDPR_Cookie.set("IABTCF_AddtlConsent", acString, 365);

      // Update the CMP state with the new TC string so that validator, vendors know about update and can read it
      reportToCmpApi(encodedString, false);
      jQuery(".vendor-switch-handler").prop("checked", false);
      jQuery(".gacm-vendor-switch-handler").prop("checked", false);
      jQuery(".gacm-vendor-all-switch-handler").prop("checked", false);
      jQuery(".vendor-all-switch-handler").prop("checked", false);
      jQuery(".purposes-all-switch-handler").prop("checked", false);
      jQuery(".purposes-switch-handler").prop("checked", false);
      jQuery(".special-features-all-switch-handler").prop("checked", false);
      jQuery(".special-features-switch-handler").prop("checked", false);
    } catch (error) {
      console.error("Error updating TCModel:", error);
    }
  }

  function selectAllUpdateTCModel() {
    try {
      Object.keys(gvl.vendors).forEach(vendorId => {
        const numVendorId = parseInt(vendorId);
        tcModel.vendorConsents.set(numVendorId);
        tcModel.vendorLegitimateInterests.set(numVendorId);
      });

      Object.keys(gvl.purposes).forEach((purposeId) => {
        const numPurposeId = parseInt(purposeId);
        tcModel.purposeConsents.set(numPurposeId);
        tcModel.purposeLegitimateInterests.set(numPurposeId);
      });

      Object.keys(gvl.specialFeatures).forEach(featureId => {
        const numFeatureId = parseInt(featureId);
        tcModel.specialFeatureOptins.set(numFeatureId);
      });

      //creating ac string for google additional consent mode

      var specVersion = "2";

      // Accept All consents to every Google Ad Tech Provider as well, matching
      // the ATP toggles switched on below.
      user_gacm_consent = allGacmVendorIds();

      // Part 3: List of user-consented vendors
      var consentedIds = user_gacm_consent.join(".");
      // Part 5: List of disclosed vendors (from gacm_data that are NOT in user_gacm_consent)
      var disclosedIds = (iabtcf.gacm_data || [])
        .map((vendor) => vendor[0])
        .filter((vendorId) => vendorId != null && vendorId !== "" && !user_gacm_consent.includes(Number(vendorId)))
        .join(".");

      // Create the AC string
      acString = `${specVersion}~${consentedIds}~dv.${disclosedIds}`;
      tcModel.addtlConsent = acString;

      // Encode the updated tcModel
      encodedString = TCString.encode(tcModel);
      // Keep the in-memory consent in step with the string just written, so
      // vendors rendered later (on scroll) and later saves use this decision.
      setUserConsentFromTCString(encodedString);
      user_iab_consent.tcString = encodedString;
      tcModel.tcString = encodedString;
      GDPR_Cookie.set("wpl_tc_string", encodedString, 365);
      GDPR_Cookie.set("IABTCF_AddtlConsent", acString, 365);

      // Update the CMP state with the new TC string so that validator, vendors know about update and can read it
      reportToCmpApi(encodedString, false);
      jQuery(".vendor-switch-handler").prop("checked", true);
      jQuery(".gacm-vendor-switch-handler").prop("checked", true);
      jQuery(".gacm-vendor-all-switch-handler").prop("checked", true);
      jQuery(".vendor-all-switch-handler").prop("checked", true);
      jQuery(".purposes-all-switch-handler").prop("checked", true);
      jQuery(".purposes-switch-handler").prop("checked", true);
      jQuery(".special-features-all-switch-handler").prop("checked", true);
      jQuery(".special-features-switch-handler").prop("checked", true);
    } catch (error) {
      console.error("Error updating TCModel:", error);
    }
  }

  (function ($) {
    "use strict";
    /**
     *  the IAB requires CMPs to host their own vendor-list.json files.  This must
     *  be set before creating any instance of the GVL class.
     */

    // Every opt-in decision reaches the TC model through the consent core,
    // including Close X and the browser privacy signals, not only the buttons.
    function onConsentChange(event) {
      if (!event || event.type !== "change") {
        return;
      }
      var action = event.action;
      if (action == "accept") {
        gvl.readyPromise.then(() => {
          updateTCModel();
        });
      } else if (action == "accept_all") {
        gvl.readyPromise.then(() => {
          selectAllUpdateTCModel();
        });
      } else if (action == "reject" || action == "dismiss" || action == "gpc" || action == "dnt") {
        gvl.readyPromise.then(() => {
          rejectTCModel();
        });
      }
    }
    if (window.WPLConsent) {
      window.WPLConsent.on(onConsentChange);
    }

    $(".vendor-all-switch-handler").click(function () {
      $(".vendor-all-switch-handler", this);
      if ($(this).is(":checked")) {
        $(".vendor-switch-handler").prop("checked", true);
        user_iab_consent.consent = [];
        user_iab_consent.legint = [];

        for (var i = 0; i < iabIds.allvendors.length; i++) {
          user_iab_consent.consent.push(iabIds.allvendors[i]);
        }

        for (var i = 0; i < iabIds.allLegintVendors.length; i++) {
          user_iab_consent.legint.push(iabIds.allLegintVendors[i]);
        }
      } else {
        $(".vendor-switch-handler").prop("checked", false);
        user_iab_consent.consent = [];
        user_iab_consent.legint = [];
      }
    });
    $(document).on("click", ".vendor-switch-handler.consent-switch", function () {
      var val = Number($(this).val());
      if ($(this).is(":checked")) {
        if (!user_iab_consent.consent.includes(val)) {
          user_iab_consent.consent.push(val);
        }
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
        $(".vendor-all-switch-handler").prop("checked", false);
        var idx = user_iab_consent.consent.indexOf(val);
        if (idx > -1) {
          user_iab_consent.consent.splice(idx, 1);
        }
      }

    });
    $(document).on("click", ".vendor-switch-handler.legint-switch", function () {
      var val = Number($(this).val());
      if ($(this).is(":checked")) {
        if (!user_iab_consent.legint.includes(val)) {
          user_iab_consent.legint.push(val);
        }
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
        $(".vendor-all-switch-handler").prop("checked", false);
        var idx = user_iab_consent.legint.indexOf(val);
        if (idx > -1) {
          user_iab_consent.legint.splice(idx, 1);
        }
      }
    });
    $(".purposes-all-switch-handler").click(function () {
      $(".purposes-all-switch-handler", this);
      if ($(this).is(":checked")) {
        $(".purposes-switch-handler").prop("checked", true);
        user_iab_consent.purpose_consent = [];
        user_iab_consent.purpose_legint = [];
        for (var i = 0; i < iabIds.allPurposes.length; i++) {
          user_iab_consent.purpose_consent.push(iabIds.allPurposes[i]);
        }
        for (var i = 0; i < iabIds.allLegintPurposes.length; i++) {
          user_iab_consent.purpose_legint.push(iabIds.allLegintPurposes[i]);
        }
      } else {
        $(".purposes-switch-handler").prop("checked", false);
        user_iab_consent.purpose_consent = [];
        user_iab_consent.purpose_legint = [];
      }
    });

    $(".purposes-switch-handler.consent-switch").click(function () {
      var val = $(this).val();
      if ($(this).is(":checked")) {
        user_iab_consent.purpose_consent.push(Number(val));
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
        $(".purposes-all-switch-handler").prop("checked", false);
        user_iab_consent.purpose_consent.splice(
          user_iab_consent.purpose_consent.indexOf(Number(val)),
          1
        );
      }
    });

    $(".purposes-switch-handler.legint-switch").click(function () {
      var val = $(this).val();
      if ($(this).is(":checked")) {
        user_iab_consent.purpose_legint.push(Number(val));
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
        $(".purposes-all-switch-handler").prop("checked", false);
        user_iab_consent.purpose_legint.splice(
          user_iab_consent.purpose_legint.indexOf(Number(val)),
          1
        );
      }
    });

    $(".special-features-all-switch-handler").click(function () {
      $(".special-features-all-switch-handler", this);
      if ($(this).is(":checked")) {
        $(".special-features-switch-handler").prop("checked", true);
        user_iab_consent.feature_consent = [];
        for (var i = 0; i < iabIds.allSpecialFeatures.length; i++) {
          user_iab_consent.feature_consent.push(
            iabIds.allSpecialFeatures[i]
          );
        }
      } else {
        $(".special-features-switch-handler").prop("checked", false);
        while (user_iab_consent.feature_consent.length) {
          user_iab_consent.feature_consent.pop();
        }
      }
    });

    $(".special-features-switch-handler.consent-switch").click(function () {
      var val = $(this).val();
      if ($(this).is(":checked")) {
        user_iab_consent.feature_consent.push(Number(val));
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
        $(".special-features-all-switch-handler").prop("checked", false);
        user_iab_consent.feature_consent.splice(
          user_iab_consent.feature_consent.indexOf(Number(val)),
          1
        );
      }
    });
    $(".gacm-vendor-all-switch-handler").click(function () {
      $(".gacm-vendor-all-switch-handler", this);
      if ($(this).is(":checked")) {
        $(".gacm-vendor-switch-handler").prop("checked", true);
        user_gacm_consent = [];

        for (var i = 0; i < iabtcf.gacm_data.length - 1; i++) {
          user_gacm_consent.push(Number(iabtcf.gacm_data[i][0]));
        }
      } else {
        $(".gacm-vendor-switch-handler").prop("checked", false);
        user_gacm_consent = [];
      }
    });
    $(".gacm-vendor-switch-handler.consent-switch").click(function () {
      var val = $(this).val();
      if ($(this).is(":checked")) {
        user_gacm_consent.push(Number(val));
        $(this).prop("checked", true);
      } else {
        $(this).prop("checked", false);
        $(".gacm-vendor-all-switch-handler").prop("checked", false);
        user_gacm_consent.splice(user_gacm_consent.indexOf(Number(val)), 1);
      }
    });
  })(jQuery);
}