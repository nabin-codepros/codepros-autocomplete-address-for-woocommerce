window.cpaiGoogleMapsInit = function () {
  // Safety check for localized script data
  if (typeof cpai_autocomplete_address === "undefined") {
    return;
  }
  // Check if jQuery is loaded (required for this script).
  if (typeof jQuery === "undefined") {
    return;
  }
  // Shared autocomplete logic (cpai-places-core.js).
  if (typeof window.CPAI_Places === "undefined") {
    return;
  }

  jQuery(function ($) {
    const resetBillingFields = () => {
      let array = [
        "billing_address_1",
        "billing_address_2",
        "billing_city",
        "billing_postcode",
        "billing_state",
        "billing_phone",
      ];
      array.forEach(function (id) {
        $("#" + id).val("");
      });
    };
    const resetShippingFields = () => {
      let array = [
        "shipping_address_1",
        "shipping_address_2",
        "shipping_city",
        "shipping_postcode",
        "shipping_state",
      ];
      array.forEach(function (id) {
        $("#" + id).val("");
      });
    };

    // Fill the checkout fields from a selected address
    // ({ address_1, city, state, postcode }, short names).
    const fillFields = (type, address) => {
      $("#" + type + "_address_1").val(address.address_1);
      $("#" + type + "_city").val(address.city);
      $("#" + type + "_postcode").val(address.postcode);
      $("#" + type + "_state").val(address.state).trigger("change");
    };

    // Attach autocomplete to the address_1 field, or update the country
    // restriction if it is already attached.
    const initAutocomplete = (
      type,
      country = cpai_autocomplete_address.specific_allowed_countries
    ) => {
      const address_id = document.getElementById(type + "_address_1");
      if (!address_id) {
        return;
      }

      // The suggestion dropdown replaces the need for WooCommerce's
      // default "House number and street name" placeholder.
      address_id.removeAttribute("placeholder");

      window.CPAI_Places.attach(address_id, {
        countries: country,
        onSelect: (address) => fillFields(type, address),
      });
    };

    const initBillingAutocomplete = (
      country = cpai_autocomplete_address.specific_allowed_countries
    ) => {
      initAutocomplete("billing", country);
    };

    const initShippingAutocomplete = (
      country = cpai_autocomplete_address.specific_allowed_countries
    ) => {
      initAutocomplete("shipping", country);
    };

    if (cpai_autocomplete_address.enable_for_billing) {
      if ($("#billing_country").val() != "") {
        initBillingAutocomplete($("#billing_country").val());
      }
      $("#billing_country").on("change", function () {
        let selectedValue = $(this).val();
        resetBillingFields();
        initBillingAutocomplete(selectedValue);
      });
    }
    if (cpai_autocomplete_address.enable_for_shipping) {
      // Initialize on page load if checkbox is already checked
      if ($("#ship-to-different-address-checkbox").is(":checked")) {
        if ($("#shipping_country").val() != "") {
          initShippingAutocomplete($("#shipping_country").val());
        }
      }

      $("#ship-to-different-address-checkbox").on("change", function () {
        if ($(this).is(":checked")) {
          if ($("#shipping_country").val() != "") {
            initShippingAutocomplete($("#shipping_country").val());
          }
        }
      });

      $("#shipping_country").on("change", function () {
        let selectedValue = $(this).val();
        resetShippingFields();
        initShippingAutocomplete(selectedValue);
      });
    }
  });
};
