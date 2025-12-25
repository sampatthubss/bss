param([string[]]$Bases=@("blog-orphanage","blog-cultural","blog-training"))
$Widths=@(1200,800,480); $Q=82
foreach($b in $Bases){
  foreach($w in $Widths){
    magick "$b.jpg" -resize "${w}x" -strip -interlace plane -quality $Q "$b-$w.jpg"
    magick "$b-$w.jpg" -define webp:method=6 -quality $Q "$b-$w.webp"
  }
}
"Done."
