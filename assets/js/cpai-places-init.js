window.cpaiGoogleMapsInit = function () {
  // Safety check for localized script data
  if (typeof cpai_autocomplete_address === "undefined") {
    return;
  }
  // Check if jQuery is loaded (required for this script).
  if (typeof jQuery === "undefined") {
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
    const getComponent = (place, type) => {
      const comp = place.address_components.find((c) => c.types.includes(type));
      return comp ? comp.short_name : "";
    };
    const initAutocomplete = (
      address_id,
      country = cpai_autocomplete_address.specific_allowed_countries
    ) => {
      const options = {
        fields: ["address_components", "geometry", "formatted_address"],
        types: ["address"],
      };

      // Only add componentRestrictions if countries array is not empty
      if (country && country.length > 0) {
        options.componentRestrictions = { country: country };
      }

      // Google's autocomplete dropdown replaces the need for WooCommerce's
      // default "House number and street name" placeholder.
      address_id.removeAttribute("placeholder");

      return new google.maps.places.Autocomplete(address_id, options);
    };
    const autocompleteListener = (
      autocomplete,
      address_id,
      city_id,
      postcode_id,
      state_id,
    ) => {
      autocomplete.addListener("place_changed", function () {
        let place = autocomplete.getPlace();
        if (place.address_components) {
          const street = (
            getComponent(place, "street_number") +
            " " +
            getComponent(place, "route")
          ).trim();
          const city =
            getComponent(place, "locality") ||
            getComponent(place, "administrative_area_level_2");
          const state = getComponent(place, "administrative_area_level_1");
          const postal_code = getComponent(place, "postal_code");
          $(address_id).val(street);
          $(city_id).val(city);
          $(postcode_id).val(postal_code);
          $(state_id).val(state).trigger("change");
        }
      });
    };

    const initBillingAutocomplete = (
      country = cpai_autocomplete_address.specific_allowed_countries
    ) => {
      let billing_autocomplete = document.getElementById("billing_address_1");
      if (billing_autocomplete) {
        let autocomplete = initAutocomplete(billing_autocomplete, country);
        autocompleteListener(
          autocomplete,
          "#billing_address_1",
          "#billing_city",
          "#billing_postcode",
          "#billing_state"
        );
      }
    };

    const initShippingAutocomplete = (
      country = cpai_autocomplete_address.specific_allowed_countries
    ) => {
      let shipping_autocomplete = document.getElementById("shipping_address_1");
      if (shipping_autocomplete) {
        let autocomplete = initAutocomplete(shipping_autocomplete, country);
        autocompleteListener(
          autocomplete,
          "#shipping_address_1",
          "#shipping_city",
          "#shipping_postcode",
          "#shipping_state",
          "#shipping_country"
        );
      }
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
