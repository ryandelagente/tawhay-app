<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo lang('sold_out_board'); ?> - <?php echo escape_output($outlet_name); ?></title>
<style>
:root{--cream:#f5ebe2;--brown:#875428;--esp:#2d1305;--red:#b42318;--ok:#2f6b3a}
*{box-sizing:border-box}
body{margin:0;background:var(--cream);color:#2a1a10;font:16px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif}
header{background:var(--esp);color:#fff;padding:14px 16px;position:sticky;top:0;z-index:2}
header h1{margin:0;font-size:22px}
header p{margin:4px 0 10px;color:#ecd9c6;font-size:14px}
.bar{display:flex;gap:8px;flex-wrap:wrap}
#search{flex:1;min-width:180px;font-size:16px;padding:10px 12px;border-radius:10px;border:0}
.filter{background:#5a3218;color:#fff;border:0;border-radius:10px;padding:10px 14px;font-size:15px;cursor:pointer}
.filter.on{background:var(--red)}
main{padding:12px 16px 40px;max-width:900px;margin:0 auto}
h2{font-size:15px;color:var(--brown);margin:18px 0 6px;text-transform:none}
.row{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#fff;border:1px solid #e2cebc;border-radius:12px;padding:10px 12px;margin:6px 0}
.row.out{border-color:var(--red);background:#fff4f2}
.name{font-weight:600}
.state{font-size:13px;color:var(--ok)}
.row.out .state{color:var(--red);font-weight:700}
.btn{min-width:150px;min-height:44px;border:0;border-radius:10px;font-size:15px;font-weight:700;cursor:pointer;background:var(--red);color:#fff}
.row.out .btn{background:var(--ok)}
.btn:disabled{opacity:.6}
#toast{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);background:var(--esp);color:#fff;padding:12px 16px;border-radius:10px;display:none;max-width:90%;z-index:5}
</style>
</head>
<body>
<header>
  <h1><?php echo lang('sold_out_board'); ?></h1>
  <p><?php echo escape_output($outlet_name); ?> · <a href="javascript:history.back()" style="color:#f2c9a0">Back</a></p>
  <div class="bar">
    <input id="search" type="search" placeholder="<?php echo lang('search_dish'); ?>" autocomplete="off">
    <button class="filter" id="only_out" type="button"><?php echo lang('sold_out'); ?> only</button>
  </div>
</header>
<main id="list">
<?php
$category = null;
foreach ($items as $item):
    if ($item->category_name !== $category):
        $category = $item->category_name; ?>
  <h2><?php echo escape_output($category); ?></h2>
<?php endif;
    $out = in_array((int)$item->id, $sold_out); ?>
  <div class="row<?php echo $out ? ' out' : ''; ?>" data-id="<?php echo (int)$item->id; ?>" data-name="<?php echo escape_output(strtolower(html_entity_decode($item->name, ENT_QUOTES, 'UTF-8'))); ?>">
    <div><div class="name"><?php echo $item->name; ?></div><div class="state"><?php echo $out ? lang('sold_out') : lang('available'); ?></div></div>
    <button class="btn" type="button"><?php echo $out ? lang('mark_available') : lang('mark_sold_out'); ?></button>
  </div>
<?php endforeach; ?>
</main>
<div id="toast" role="status"></div>
<script src="<?php echo asset_url('assets/POS/js/jquery-3.3.1.min.js'); ?>"></script>
<script>
{
  const base_url = "<?php echo base_url(); ?>";
  const csrf_name = "<?php echo $this->security->get_csrf_token_name(); ?>";
  const csrf_hash = "<?php echo $this->security->get_csrf_hash(); ?>";
  const txt = {
    sold_out: <?php echo json_encode(lang('sold_out')); ?>,
    available: <?php echo json_encode(lang('available')); ?>,
    mark_sold_out: <?php echo json_encode(lang('mark_sold_out')); ?>,
    mark_available: <?php echo json_encode(lang('mark_available')); ?>,
    told: <?php echo json_encode(lang('sold_out_orders_told')); ?>
  };
  let only_out = false;
  const toast = function (msg) {
    $("#toast").text(msg).fadeIn(150);
    clearTimeout(toast.t);
    toast.t = setTimeout(function () { $("#toast").fadeOut(300); }, 3500);
  };
  const filter = function () {
    const q = $("#search").val().toLowerCase().trim();
    $(".row").each(function () {
      const show = (!q || $(this).data("name").indexOf(q) > -1) && (!only_out || $(this).hasClass("out"));
      $(this).toggle(show);
    });
    $("h2").each(function () {
      $(this).toggle($(this).nextUntil("h2", ".row:visible").length > 0);
    });
  };
  $("#search").on("input", filter);
  $("#only_out").on("click", function () {
    only_out = !only_out;
    $(this).toggleClass("on", only_out);
    filter();
  });
  $("#list").on("click", ".btn", function () {
    const row = $(this).closest(".row");
    const btn = $(this);
    const make_out = row.hasClass("out") ? 0 : 1;
    btn.prop("disabled", true);
    const data = {food_menu_id: row.data("id"), sold_out: make_out};
    data[csrf_name] = csrf_hash;
    $.ajax({url: base_url + "SoldOut/toggle", method: "POST", dataType: "json", data: data})
      .done(function (res) {
        if (!res || !res.status) {
          toast((res && res.message) || "Could not save. Try again.");
          return;
        }
        row.toggleClass("out", res.sold_out == 1);
        row.find(".state").text(res.sold_out == 1 ? txt.sold_out : txt.available);
        btn.text(res.sold_out == 1 ? txt.mark_available : txt.mark_sold_out);
        const name = row.find(".name").text();
        toast(res.sold_out == 1 ? name + ": " + txt.sold_out + ". " + txt.told + " " + res.told : name + ": " + txt.available);
        filter();
      })
      .fail(function (xhr) {
        if (xhr.status == 401 && xhr.responseJSON && xhr.responseJSON.redirect) {
          window.location.href = xhr.responseJSON.redirect;
          return;
        }
        toast("Could not save. Check the connection and try again.");
      })
      .always(function () { btn.prop("disabled", false); });
  });
}
</script>
</body>
</html>
