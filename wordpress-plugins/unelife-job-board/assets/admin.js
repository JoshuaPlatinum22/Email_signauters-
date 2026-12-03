/* Media Library picker for the position description field. */
jQuery(function ($) {
  $(document).on("click", ".ulj-media", function (e) {
    e.preventDefault();
    var target = $("#" + $(this).data("target"));
    var frame = wp.media({
      title: "Choose the position description",
      button: { text: "Use this file" },
      multiple: false
    });
    frame.on("select", function () {
      var file = frame.state().get("selection").first().toJSON();
      target.val(file.url).trigger("change");
    });
    frame.open();
  });
});
